<?php
/* Change this to your own time zone (used for interview times) */
date_default_timezone_set('Asia/Kolkata');

/* Never show raw PHP / database errors to users (NFR "Reliability") */
ini_set('display_errors', '0');
error_reporting(E_ALL);
function ekta_is_local() { return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true); }
function ekta_log($msg) { @file_put_contents(__DIR__ . '/hireswipe_error.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND); error_log('[HireSwipe] ' . $msg); }
function ekta_friendly_error($detail = '') {
    if (!headers_sent()) http_response_code(500);
    $ajax = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'json') !== false) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']));
    if ($ajax) { echo json_encode(['ok' => false, 'msg' => 'Something went wrong please try again later.']); return; }
    // on your own computer (localhost) the real reason is shown so it can be fixed; visitors on a live server only see the friendly text
    $dev = ($detail !== '' && ekta_is_local()) ? '<p style="text-align:left;background:#f7f6fd;border-radius:12px;padding:12px;font:12px/1.5 monospace;color:#475569;word-break:break-word"><b>Developer info (only shown on localhost):</b><br>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</p>' : '';
    echo '<!DOCTYPE html><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Error</title>'
       . '<body style="font-family:Segoe UI,Arial,sans-serif;background:#f3f1fb;margin:0;padding:24px"><div style="max-width:480px;margin:10vh auto;background:#fff;border-radius:22px;padding:28px;text-align:center;box-shadow:0 10px 30px rgba(60,40,120,.12)">'
       . '<div style="font-size:42px">😕</div><h2 style="margin:8px 0;color:#5b21b6">Something went wrong please try again later.</h2>' . $dev
       . '<p><a href="javascript:history.back()" style="color:#6a11cb">Go back</a></p></div></body>';
}
set_exception_handler(function ($e) { $m = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(); ekta_log($m); ekta_friendly_error($m); });
register_shutdown_function(function () {      // fatal errors (not exceptions) end up here
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $m = 'Fatal: ' . $e['message'] . ' @ ' . basename($e['file']) . ':' . $e['line']; ekta_log($m);
        if (!headers_sent()) { ob_get_level() && @ob_end_clean(); ekta_friendly_error($m); }
    }
});

/* Signed-in users stay signed in until they sign out (A3): 30-day cookie */
ini_set('session.gc_maxlifetime', (string)(86400 * 30));
session_set_cookie_params(['lifetime' => 86400 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

/* Phase 1 working settings (the client confirms the real values later; see README "Assumptions") */
const CURRENCY = '₹';
const TRIAL_DAYS = 14;
const PAGE_SIZE = 10;
function PLANS() {          // prices are placeholders until the client confirms them
    return ['monthly'   => ['Monthly',   30,  499,  'Billed every month'],
            'quarterly' => ['Quarterly', 90,  1299, 'Save 13% every 3 months'],
            'yearly'    => ['Yearly',    365, 4499, 'Best value for the year']];
}
/* optional local overrides that are NOT committed to Git (Google keys etc.) */
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';
if (!defined('GOOGLE_CLIENT_ID'))     define('GOOGLE_CLIENT_ID', '');
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', '');

/* =====================================================================
   STORAGE  (MySQL database through PDO, settings in db_config.php)
   ===================================================================== */
require_once __DIR__ . (is_file(__DIR__ . '/db_config.php') ? '/db_config.php' : '/db_config.sample.php');   // no db_config.php yet: XAMPP defaults (root, empty password)
const EKTA_JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

/* friendly error page when MySQL cannot be reached */
function db_fail($e) {
    http_response_code(500);
    $c = EKTA_DB();
    echo '<!DOCTYPE html><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Database not connected</title>'
       . '<body style="font-family:Segoe UI,Arial,sans-serif;background:#f3f1fb;margin:0;padding:24px"><div style="max-width:560px;margin:8vh auto;background:#fff;border-radius:22px;padding:28px;box-shadow:0 10px 30px rgba(60,40,120,.12)">'
       . '<h2 style="margin:0 0 8px;color:#b91c1c">Database not connected</h2>'
       . '<p style="color:#475569">HireSwipe could not open the MySQL database. Start MySQL (XAMPP / WAMP) and check <b>db_config.php</b>:</p>'
       . '<p style="background:#f7f6fd;border-radius:12px;padding:12px;font-family:monospace;font-size:14px">host: ' . e($c['host']) . ':' . e($c['port']) . '<br>database: ' . e($c['name']) . '<br>user: ' . e($c['user']) . '</p>'
       . '<p style="color:#64748b;font-size:13px">Error: ' . e($e->getMessage()) . '</p></div></body>';
    exit;
}

/* one PDO connection per request; creates the database + tables when they do not exist yet */
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = EKTA_DB();
    try {
        $pdo = new PDO('mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';charset=utf8mb4', $c['user'], $c['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $name = '`' . str_replace('`', '', $c['name']) . '`';
        try { $pdo->exec("CREATE DATABASE IF NOT EXISTS $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); } catch (Throwable $x) {}   // hosting: DB already exists
        $pdo->exec("USE $name");
        if (!$pdo->query("SHOW TABLES LIKE 'subscriptions'")->fetchColumn()) {     // first run, or an older version of the database
            $fresh = !$pdo->query("SHOW TABLES LIKE 'interviews'")->fetchColumn();
            foreach (db_schema() as $sql) $pdo->exec($sql);
            if ($fresh) db_import_old_file();
        }
        if (!(int)$pdo->query('SELECT COUNT(*) FROM industries')->fetchColumn()) {
            $ins = $pdo->prepare('INSERT IGNORE INTO industries (name, description) VALUES (?, ?)');
            foreach (INDUSTRY_LIST() as $n) $ins->execute([$n, $n . ' industry']);
        }
    } catch (Throwable $e) { db_fail($e); }
    return $pdo;
}

/* the tables (same SQL is in database.sql). "data" keeps the full record as JSON, the other columns are searchable copies. */
function db_schema() {
    $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS users (
            seq INT AUTO_INCREMENT PRIMARY KEY, id BIGINT NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '',
            phone VARCHAR(20) NULL, email VARCHAR(190) NULL, role VARCHAR(10) NULL, profile_done TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NULL, data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), UNIQUE KEY uq_email (email), UNIQUE KEY uq_phone (phone)) $t",
        "CREATE TABLE IF NOT EXISTS jobs (
            seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, employer_id BIGINT NOT NULL DEFAULT 0,
            title VARCHAR(160) NOT NULL DEFAULT '', company VARCHAR(160) NOT NULL DEFAULT '', status VARCHAR(12) NOT NULL DEFAULT 'open',
            created_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), KEY ix_employer (employer_id)) $t",
        "CREATE TABLE IF NOT EXISTS otps (
            phone VARCHAR(20) NOT NULL PRIMARY KEY, expires_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL) $t",
        "CREATE TABLE IF NOT EXISTS resets (
            email VARCHAR(190) NOT NULL PRIMARY KEY, expires_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL) $t",
        "CREATE TABLE IF NOT EXISTS interviews (
            seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, meeting_id VARCHAR(20) NOT NULL DEFAULT '',
            employer_id BIGINT NOT NULL DEFAULT 0, seeker_id BIGINT NOT NULL DEFAULT 0, title VARCHAR(160) NOT NULL DEFAULT '',
            start_time INT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'scheduled', data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), KEY ix_meeting (meeting_id), KEY ix_employer (employer_id), KEY ix_seeker (seeker_id)) $t",
        "CREATE TABLE IF NOT EXISTS applications (
            seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, job_id VARCHAR(40) NOT NULL DEFAULT '', employer_id BIGINT NOT NULL DEFAULT 0,
            seeker_id BIGINT NOT NULL DEFAULT 0, applied TINYINT(1) NOT NULL DEFAULT 0, seeker_interested TINYINT(1) NOT NULL DEFAULT 0,
            employer_interested TINYINT(1) NOT NULL DEFAULT 0, video_link VARCHAR(255) NULL, created_at INT NOT NULL DEFAULT 0, updated_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), UNIQUE KEY uq_pair (job_id, seeker_id), KEY ix_employer (employer_id), KEY ix_seeker (seeker_id)) $t",
        "CREATE TABLE IF NOT EXISTS invitations (
            seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, employer_id BIGINT NOT NULL DEFAULT 0, seeker_id BIGINT NOT NULL DEFAULT 0,
            job_id VARCHAR(40) NOT NULL DEFAULT '', status VARCHAR(12) NOT NULL DEFAULT 'pending', created_at INT NOT NULL DEFAULT 0, updated_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), UNIQUE KEY uq_pair (job_id, seeker_id), KEY ix_employer (employer_id), KEY ix_seeker (seeker_id)) $t",
        "CREATE TABLE IF NOT EXISTS notifications (
            seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, user_id BIGINT NOT NULL DEFAULT 0, role VARCHAR(10) NOT NULL DEFAULT '',
            type VARCHAR(30) NOT NULL DEFAULT '', title VARCHAR(190) NOT NULL DEFAULT '', is_read TINYINT(1) NOT NULL DEFAULT 0, created_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), KEY ix_user (user_id, role)) $t",
        "CREATE TABLE IF NOT EXISTS subscriptions (
            seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, user_id BIGINT NOT NULL DEFAULT 0, plan VARCHAR(12) NOT NULL DEFAULT 'trial',
            start_at INT NOT NULL DEFAULT 0, end_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL,
            UNIQUE KEY uq_id (id), KEY ix_user (user_id)) $t",
        "CREATE TABLE IF NOT EXISTS industries (
            id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, description VARCHAR(255) NOT NULL DEFAULT '', UNIQUE KEY uq_name (name)) $t",
    ];
}

/* how each record maps to its searchable columns. list = rows kept in order; otherwise keyed by phone / email */
function db_spec() {
    $s = fn($v, $n) => preg_match('/^.{0,' . (int)$n . '}/us', (string)$v, $m) ? $m[0] : '';
    $nul = fn($v) => ($v === null || $v === '') ? null : (string)$v;
    return [
        'users' => ['key' => 'id', 'list' => true, 'map' => fn($u) => [
            'id' => (int)$u['id'], 'name' => $s($u['name'] ?? '', 120), 'phone' => $nul($u['phone'] ?? null), 'email' => $nul($u['email'] ?? null),
            'role' => $nul($u['role'] ?? null), 'profile_done' => empty($u['profile_done']) ? 0 : 1,
            'created_at' => !empty($u['created_at']) && strtotime($u['created_at']) ? date('Y-m-d H:i:s', strtotime($u['created_at'])) : null]],
        'jobs' => ['key' => 'id', 'list' => true, 'map' => fn($j) => [
            'id' => (string)$j['id'], 'employer_id' => (int)($j['employer_id'] ?? 0), 'title' => $s($j['title'] ?? '', 160), 'company' => $s($j['company'] ?? '', 160),
            'status' => $s($j['status'] ?? 'open', 12), 'created_at' => (int)($j['created_at'] ?? 0)]],
        'otps' => ['key' => 'phone', 'list' => false, 'map' => fn($r, $k) => ['phone' => (string)$k, 'expires_at' => (int)($r['expires_at'] ?? 0)]],
        'resets' => ['key' => 'email', 'list' => false, 'map' => fn($r, $k) => ['email' => (string)$k, 'expires_at' => (int)($r['expires_at'] ?? 0)]],
        'interviews' => ['key' => 'id', 'list' => true, 'map' => fn($i) => [
            'id' => (string)$i['id'], 'meeting_id' => $s($i['meeting_id'] ?? '', 20), 'employer_id' => (int)($i['employer_id'] ?? 0), 'seeker_id' => (int)($i['seeker_id'] ?? 0),
            'title' => $s($i['title'] ?? '', 160), 'start_time' => (int)($i['start'] ?? 0), 'status' => $s($i['status'] ?? 'scheduled', 20)]],
        'applications' => ['key' => 'id', 'list' => true, 'map' => fn($a) => [
            'id' => (string)$a['id'], 'job_id' => $s($a['job_id'] ?? '', 40), 'employer_id' => (int)($a['employer_id'] ?? 0), 'seeker_id' => (int)($a['seeker_id'] ?? 0),
            'applied' => empty($a['applied']) ? 0 : 1, 'seeker_interested' => empty($a['seeker_interested']) ? 0 : 1, 'employer_interested' => empty($a['employer_interested']) ? 0 : 1,
            'video_link' => $s($a['video_link'] ?? '', 255) ?: null, 'created_at' => (int)($a['created_at'] ?? 0), 'updated_at' => (int)($a['updated_at'] ?? 0)]],
        'invitations' => ['key' => 'id', 'list' => true, 'map' => fn($v) => [
            'id' => (string)$v['id'], 'employer_id' => (int)($v['employer_id'] ?? 0), 'seeker_id' => (int)($v['seeker_id'] ?? 0), 'job_id' => $s($v['job_id'] ?? '', 40),
            'status' => $s($v['status'] ?? 'pending', 12), 'created_at' => (int)($v['created_at'] ?? 0), 'updated_at' => (int)($v['updated_at'] ?? 0)]],
        'notifications' => ['key' => 'id', 'list' => true, 'map' => fn($n) => [
            'id' => (string)$n['id'], 'user_id' => (int)($n['user_id'] ?? 0), 'role' => $s($n['role'] ?? '', 10), 'type' => $s($n['type'] ?? '', 30),
            'title' => $s($n['title'] ?? '', 190), 'is_read' => empty($n['read']) ? 0 : 1, 'created_at' => (int)($n['at'] ?? 0)]],
        'subscriptions' => ['key' => 'id', 'list' => true, 'map' => fn($x) => [
            'id' => (string)$x['id'], 'user_id' => (int)($x['user_id'] ?? 0), 'plan' => $s($x['plan'] ?? 'trial', 12), 'start_at' => (int)($x['start'] ?? 0), 'end_at' => (int)($x['end'] ?? 0)]],
    ];
}

/* read everything from MySQL into the same array the pages always used: users, otps, resets, jobs, interviews */
function db_load() {
    $pdo = db();
    $d = []; $snap = [];
    foreach (db_spec() as $t => $sp) {
        $d[$t] = []; $snap[$t] = [];
        $rows = $pdo->query('SELECT `' . $sp['key'] . '` AS k, data FROM `' . $t . '`' . ($sp['list'] ? ' ORDER BY seq' : ''))->fetchAll();
        foreach ($rows as $r) {
            $rec = json_decode($r['data'], true);
            if (!is_array($rec)) continue;
            if ($sp['list']) $d[$t][] = $rec; else $d[$t][$r['k']] = $rec;
            $snap[$t][(string)$r['k']] = md5(json_encode($rec, EKTA_JSON));
        }
    }
    $GLOBALS['EKTA_SNAP'] = $snap;       // what the database held at load time: db_save writes only the differences
    return $d;
}

/* write the changes (new / edited / removed records) back to MySQL in one transaction */
function db_save($d) {
    $pdo = db();
    if (!isset($GLOBALS['EKTA_SNAP'])) db_load();
    $snap = $GLOBALS['EKTA_SNAP'];
    $pdo->beginTransaction();
    try {
        foreach (db_spec() as $t => $sp) {
            $seen = [];
            foreach (($d[$t] ?? []) as $k => $rec) {
                $cols = $sp['map']($rec, $k);
                $key  = (string)$cols[$sp['key']];
                $json = json_encode($rec, EKTA_JSON);
                $seen[$key] = true;
                $h = md5($json);
                if (($snap[$t][$key] ?? null) === $h) continue;           // unchanged
                $cols['data'] = $json;
                $names = array_keys($cols);
                $upd = array_map(fn($n) => "`$n`=VALUES(`$n`)", array_values(array_diff($names, [$sp['key']])));
                $pdo->prepare('INSERT INTO `' . $t . '` (`' . implode('`,`', $names) . '`) VALUES (' . implode(',', array_fill(0, count($names), '?')) . ') ON DUPLICATE KEY UPDATE ' . implode(',', $upd))
                    ->execute(array_values($cols));
                $snap[$t][$key] = $h;
            }
            foreach (array_keys($snap[$t] ?? []) as $key) {
                if (isset($seen[(string)$key])) continue;                    // removed
                $pdo->prepare('DELETE FROM `' . $t . '` WHERE `' . $sp['key'] . '` = ?')->execute([(string)$key]);
                unset($snap[$t][$key]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    $GLOBALS['EKTA_SNAP'] = $snap;
}

/* load -> change -> save, with a MySQL lock so fast swipes never overwrite each other */
function db_update(callable $fn) {
    $pdo = db();
    $pdo->query("SELECT GET_LOCK('ekta_data', 15)")->fetchColumn();
    try {
        $d = db_load();
        $res = $fn($d);
        db_save($d);
        return $res;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('ekta_data')")->fetchColumn();
    }
}

/* one-time: if an old data.php (file storage) exists, copy it into MySQL, then rename it data.php.imported */
function db_import_old_file() {
    $f = __DIR__ . '/data.php';
    if (!is_file($f)) return;
    $raw = file_get_contents($f);
    $old = json_decode(substr($raw, strpos($raw, "\n") + 1), true);
    if (!is_array($old) || empty($old['users'])) return;
    $GLOBALS['EKTA_SNAP'] = null; unset($GLOBALS['EKTA_SNAP']);
    db_save($old + ['users' => [], 'otps' => [], 'resets' => [], 'jobs' => [], 'interviews' => [], 'applications' => [], 'invitations' => [], 'notifications' => [], 'subscriptions' => []]);
    @rename($f, $f . '.imported');
}
function find_user($d, $field, $value) {
    foreach ($d['users'] as $u) if ((string)$u[$field] === (string)$value) return $u;
    return null;
}
function user_index($d, $id) {
    foreach ($d['users'] as $i => $u) if ((string)$u['id'] === (string)$id) return $i;
    return null;
}

/* =====================================================================
   BASIC HELPERS
   ===================================================================== */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function header_html($title) {
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#5b21b6"><meta name="mobile-web-app-capable" content="yes"><title>'
        . e($title) . '</title><link rel="stylesheet" href="style.css?v=' . (int)@filemtime(__DIR__ . '/style.css') . '"></head><body><div class="auth-hero"><div class="hero-logo">🤝</div><h1>HireSwipe</h1><p class="tagline">Efficient recruitment processes</p><p>Find the right job. Hire the right people.</p>'
        . '<ul class="auth-points"><li><span>🎯</span>Swipe jobs or candidates, just like an app</li><li><span>🗺️</span>Post jobs with a real map location</li><li><span>🎥</span>Schedule and join video interviews</li></ul>'
        . '</div><div class="card"><h2>' . e($title) . '</h2>';
}
function footer_html() { echo '</div><script src="validation.js"></script></body></html>'; }

/* ---------- Validation (server side; validation.js checks the same in the browser) ---------- */
function err($errors, $f) { return isset($errors[$f]) ? '<div class="field-error">' . e($errors[$f]) . '</div>' : ''; }
function cls($errors, $f) { return isset($errors[$f]) ? ' class="invalid"' : ''; }
function v_name($s) {
    if ($s === '') return 'Enter a valid name.';
    if (preg_match_all('/./us', $s) < 2) return 'Enter a valid name.';
    if (!preg_match("/^[\p{L}][\p{L} .'-]*$/u", $s)) return 'Enter a valid name.';
    return '';
}
function v_phone($digits) {
    if ($digits === '') return 'Enter a valid phone number.';
    if (!preg_match('/^\d{10,15}$/', $digits)) return 'Enter a valid phone number.';
    return '';
}
function v_email($s) {
    if ($s === '') return 'Enter a valid email.';
    if (!filter_var($s, FILTER_VALIDATE_EMAIL)) return 'Enter a valid email.';
    return '';
}
function v_pass($s) {
    if ($s === '') return 'Enter a valid password.';
    if (strlen($s) < 6) return 'Enter a valid password.';
    return '';
}

function require_login() {
    if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
}
function current_user() {
    $d = db_load();
    $i = user_index($d, $_SESSION['user_id'] ?? 0);
    if ($i === null) { session_destroy(); header('Location: login.php'); exit; }
    return $d['users'][$i];
}
function csrf() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_ok() {
    return isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }


/* the rest of the application code */
require __DIR__ . '/app_lib.php';
require __DIR__ . '/flow_lib.php';
require __DIR__ . '/profile_lib.php';
