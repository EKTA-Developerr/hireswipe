<?php
/* Change this to your own time zone (used for interview times) */
date_default_timezone_set('Asia/Kolkata');
session_start();

/* =====================================================================
   STORAGE  (MySQL database through PDO, settings in db_config.php)
   ===================================================================== */
require_once __DIR__ . '/db_config.php';
const EKTA_JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

/* friendly error page when MySQL cannot be reached */
function db_fail($e) {
    http_response_code(500);
    $c = EKTA_DB();
    echo '<!DOCTYPE html><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Database not connected</title>'
       . '<body style="font-family:Segoe UI,Arial,sans-serif;background:#f3f1fb;margin:0;padding:24px"><div style="max-width:560px;margin:8vh auto;background:#fff;border-radius:22px;padding:28px;box-shadow:0 10px 30px rgba(60,40,120,.12)">'
       . '<h2 style="margin:0 0 8px;color:#b91c1c">Database not connected</h2>'
       . '<p style="color:#475569">Ekta could not open the MySQL database. Start MySQL (XAMPP / WAMP) and check <b>db_config.php</b>:</p>'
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
        if (!$pdo->query("SHOW TABLES LIKE 'interviews'")->fetchColumn()) {
            foreach (db_schema() as $sql) $pdo->exec($sql);
            db_import_old_file();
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
    db_save($old + ['users' => [], 'otps' => [], 'resets' => [], 'jobs' => [], 'interviews' => []]);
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
        . e($title) . '</title><link rel="stylesheet" href="style.css"></head><body><div class="auth-hero"><div class="hero-logo">🤝</div><h1>Ekta</h1><p>Find the right job. Hire the right people.</p>'
        . '<ul class="auth-points"><li><span>🎯</span>Swipe jobs or candidates, just like an app</li><li><span>🗺️</span>Post jobs with a real map location</li><li><span>🎥</span>Schedule and join video interviews</li></ul>'
        . '</div><div class="card"><h2>' . e($title) . '</h2>';
}
function footer_html() { echo '</div><script src="validation.js"></script></body></html>'; }

/* ---------- Validation (server side; validation.js checks the same in the browser) ---------- */
function err($errors, $f) { return isset($errors[$f]) ? '<div class="field-error">' . e($errors[$f]) . '</div>' : ''; }
function cls($errors, $f) { return isset($errors[$f]) ? ' class="invalid"' : ''; }
function v_name($s) {
    if ($s === '') return 'Full name is required.';
    if (preg_match_all('/./us', $s) < 2) return 'Name must be at least 2 characters.';
    if (!preg_match("/^[\p{L}][\p{L} .'-]*$/u", $s)) return 'Name can contain only letters and spaces.';
    return '';
}
function v_phone($digits) {
    if ($digits === '') return 'Phone number is required.';
    if (!preg_match('/^\d{10,15}$/', $digits)) return 'Phone must be 10 to 15 digits.';
    return '';
}
function v_email($s) {
    if ($s === '') return 'Email is required.';
    if (!filter_var($s, FILTER_VALIDATE_EMAIL)) return 'Enter a valid email address.';
    return '';
}
function v_pass($s) {
    if ($s === '') return 'Password is required.';
    if (strlen($s) < 6) return 'Password must be at least 6 characters.';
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

/* =====================================================================
   OPTION LISTS (setup form)
   ===================================================================== */
function QUALIFICATIONS() { return ['10th Pass', '12th Pass', 'ITI / Diploma', "Bachelor's Degree", "Master's Degree", 'PhD', 'Other']; }
function EXPERIENCES()    { return ['Fresher (no experience)', 'Less than 1 year', '1 - 3 years', '3 - 5 years', '5 - 10 years', '10+ years']; }
function EMP_TYPES()      { return ['Full-time', 'Part-time', 'Contract', 'Freelance', 'Internship', 'Remote']; }
function INDUSTRIES()     { return ['IT & Software', 'Healthcare', 'Education', 'Finance & Banking', 'Retail & Sales', 'Manufacturing',
                                    'Hospitality', 'Construction', 'Marketing & Media', 'Logistics', 'Customer Support']; }
function NATIONALITIES()  { return ['Indian', 'Nepali', 'Bangladeshi', 'Sri Lankan', 'Pakistani', 'American', 'British', 'Canadian',
                                    'Australian', 'Emirati', 'Singaporean', 'German', 'French', 'Other']; }

/* =====================================================================
   UPLOADS (profile picture + CV)
   ===================================================================== */
function upload_dir() {
    $main = __DIR__ . '/uploads';
    if (!is_dir($main)) @mkdir($main, 0755);
    if (is_dir($main) && is_writable($main)) {
        if (!file_exists($main . '/.htaccess')) @file_put_contents($main . '/.htaccess', "Require all denied\n");
        return $main;
    }
    $tmp = sys_get_temp_dir() . '/ekta_uploads';   // fallback if folder is not writable
    if (!is_dir($tmp)) @mkdir($tmp, 0755);
    return $tmp;
}
/* returns [saved_name|null, error|null, original_name|null] */
function save_upload($f, $exts, $label) {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null, null];
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > 2 * 1024 * 1024)
        return [null, "$label is too big (max 2 MB).", null];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, "$label upload failed. Please try again.", null];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true)) return [null, "$label must be " . strtoupper(implode(' / ', $exts)) . '.', null];
    $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 8);
    $ok = false;
    if ($ext === 'jpg' || $ext === 'jpeg') $ok = substr($head, 0, 3) === "\xFF\xD8\xFF";
    elseif ($ext === 'png')  $ok = substr($head, 0, 8) === "\x89PNG\r\n\x1a\n";
    elseif ($ext === 'webp') $ok = substr($head, 0, 4) === 'RIFF';
    elseif ($ext === 'pdf')  $ok = substr($head, 0, 4) === '%PDF';
    elseif ($ext === 'docx') $ok = substr($head, 0, 2) === 'PK';
    elseif ($ext === 'doc')  $ok = substr($head, 0, 4) === "\xD0\xCF\x11\xE0";
    if (!$ok) return [null, "$label file looks damaged or is the wrong type.", null];
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $name))
        return [null, "Could not save $label. The folder is not writable.", null];
    $orig = preg_replace('/[^A-Za-z0-9._ -]/', '', basename($f['name']));
    return [$name, null, $orig];
}

/* =====================================================================
   JOBS
   ===================================================================== */
function all_jobs() {
    static $jobs = null;
    if ($jobs === null) {
        $jobs = [];
        $posted = array_reverse(db_load()['jobs'] ?? []);                 // newest employer jobs first
        foreach ($posted as $pj) if (($pj['status'] ?? 'open') === 'open') $jobs[] = job_from_post($pj);
        $jobs = array_merge($jobs, require __DIR__ . '/jobs_data.php');
    }
    return $jobs;
}
/* a job posted by an employer, in the same shape as the sample jobs */
function job_from_post($pj) {
    $k = max(0, (int)array_search($pj['industry'], INDUSTRIES(), true));
    $icons  = ['💻', '🩺', '📚', '🏦', '🛍️', '⚙️', '🏨', '🏗️', '📣', '🚚', '🎧'];
    $colors = ['#6a11cb', '#e11d48', '#8b5cf6', '#0ea5a4', '#ea580c', '#475569', '#16a34a', '#b45309', '#db2777', '#2563eb', '#0891b2'];
    return ['id' => $pj['id'], 'title' => $pj['title'], 'company' => $pj['company'], 'location' => $pj['location'],
            'type' => $pj['emp_type'], 'industry' => $pj['industry'], 'min' => (int)$pj['min'], 'max' => (int)$pj['max'],
            'exp' => $pj['exp'], 'icon' => $icons[$k % 11], 'color' => $colors[$k % 11], 'desc' => $pj['desc'],
            'req' => $pj['req'] ?: ['See the job description'], 'employer_id' => $pj['employer_id'],
            'workplace' => $pj['workplace'], 'lat' => $pj['lat'] ?? null, 'lng' => $pj['lng'] ?? null, 'posted' => $pj['created_at'] ?? 0];
}
function WORKPLACES() { return ['On-site', 'Hybrid', 'Remote']; }
function JOB_EMP_TYPES() { return ['Full-time', 'Part-time', 'Contract', 'Freelance', 'Internship']; }
function job_by_id($id) {
    foreach (all_jobs() as $j) if ($j['id'] === (string)$id) return $j;
    return null;
}
function salary_text($j) { return '₹' . number_format($j['min']) . ' - ₹' . number_format($j['max']) . ' / month'; }

function match_score($job, $p) {
    $s = 40;
    if (in_array($job['industry'], $p['industries'] ?? [], true)) $s += 30;
    if (in_array($job['type'], $p['emp_types'] ?? [], true))      $s += 15;
    if (!empty($p['salary']) && $job['max'] >= $p['salary'])      $s += 15;
    return min(99, $s);
}
function has_applied($u, $jobId) {
    foreach ($u['applied'] ?? [] as $a) if ($a['job_id'] === $jobId) return true;
    return false;
}
function apply_to(&$u, $jobId, $source) {
    if (!has_applied($u, $jobId)) $u['applied'][] = ['job_id' => $jobId, 'source' => $source, 'at' => time()];
    $u['swipes'][$jobId] = 'right';
    $u['invites'] = array_values(array_filter($u['invites'] ?? [], fn($iv) => $iv['job_id'] !== $jobId));
}
/* a few starter invitations after the profile is completed (sample data) */
function seed_invites(&$u) {
    if (!empty($u['invites_seeded'])) return;
    $p = $u['profile'] ?? [];
    $mine = $other = [];
    foreach (all_jobs() as $j) {
        if (has_applied($u, $j['id'])) continue;
        if (in_array($j['industry'], $p['industries'] ?? [], true)) $mine[] = $j; else $other[] = $j;
    }
    $pick = array_slice(array_merge($mine, $other), 0, 3);
    foreach ($pick as $k => $j) $u['invites'][] = ['job_id' => $j['id'], 'at' => time() - $k * 5400];
    $u['invites_seeded'] = true;
}
function profile_done($u) { return !empty($u['profile_done']); }

/* =====================================================================
   APP LAYOUT (after login)
   ===================================================================== */
function app_head($title) {
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#5b21b6"><meta name="mobile-web-app-capable" content="yes">'
       . '<title>' . e($title) . '</title><link rel="stylesheet" href="style.css"></head><body class="app"><div class="app-wrap">';
}
function app_foot($active = '', $badge = 0, $role = 'work') {
    echo '</div>';
    if ($active !== '') {
        $items = $role === 'hire'
            ? ['hire' => ['hire.php', '🏠', 'Home'], 'postjob' => ['postjob.php', '➕', 'Post Job'],
               'interview' => ['interview.php', '🎥', 'Interview'], 'account' => ['account.php', '👤', 'Profile']]
            : ['home' => ['home.php', '🏠', 'Home'], 'apply' => ['apply.php', '📋', 'Apply'],
               'interview' => ['interview.php', '🎥', 'Interview'], 'profile' => ['profile.php', '👤', 'Profile']];
        $me = current_user();
        echo '<nav class="tabbar"><div class="sb-brand"><span class="sb-logo">🤝</span><b>Ekta</b></div>';
        foreach ($items as $k => $it) {
            echo '<a href="' . $it[0] . '" class="' . ($active === $k ? 'on' : '') . '"><span class="ic">' . $it[1] . '</span>' . $it[2];
            if ($k === 'apply' && $badge > 0) echo '<b class="dot">' . (int)$badge . '</b>';
            echo '</a>';
        }
        echo '<div class="sb-user">' . avatar_html($me, 'avatar sb-av') . '<div><b>' . e($me['name'] ?? '') . '</b><small>'
           . ($role === 'hire' ? 'Employer' : 'Job seeker') . '</small></div></div>'
           . '<a class="sb-out" href="logout.php"><span class="ic">🚪</span>Logout</a>';
        echo '</nav>';
    }
    echo '<script src="ui.js"></script></body></html>';
}
function avatar_html($u, $cls = 'avatar') {
    $p = $u['profile'] ?? [];
    if (!empty($p['picture']))
        return '<img class="' . $cls . '" src="file.php?t=pic&v=' . (int)($p['updated'] ?? 0) . '" alt="">';
    return '<div class="' . $cls . ' ph">' . e(strtoupper(substr($u['name'], 0, 1))) . '</div>';
}

/* =====================================================================
   ROLES  (a user picks ONE option once: 'work' = job seeker, 'hire' = employer)
   ===================================================================== */
function user_role($u) { return $u['role'] ?? (profile_done($u) ? 'work' : null); }
function home_for($role) { return $role === 'hire' ? 'hire.php' : 'home.php'; }
/* use at the top of a page: only this role may open it */
function require_role($want) {
    $u = current_user();
    $r = user_role($u);
    if ($r === null)  { header('Location: dashboard.php'); exit; }      // must choose first
    if ($r !== $want) { header('Location: ' . home_for($r)); exit; }     // other option is locked
    return $u;
}

/* =====================================================================
   TIME + IMAGES
   ===================================================================== */
function time_ago($ts) {
    $s = max(0, time() - (int)$ts);
    if ($s < 60)        return 'Just now';
    if ($s < 3600)      return floor($s / 60) . ' min ago';
    if ($s < 86400)     return floor($s / 3600) . ' hr ago';
    if ($s < 7 * 86400) { $n = (int)floor($s / 86400); return $n . ' day' . ($n > 1 ? 's' : '') . ' ago'; }
    return date('d M Y', (int)$ts);
}
/* picture URL of any user (profile pictures are visible to logged-in users) */
function pic_src($u) {
    $p = $u['profile'] ?? [];
    return empty($p['picture']) ? '' : 'file.php?t=pic&u=' . (int)$u['id'] . '&v=' . (int)($p['updated'] ?? 0);
}
function avatar_color($seed) {
    $c = ['#6a11cb', '#2575fc', '#0ea5a4', '#e11d48', '#f59e0b', '#8b5cf6', '#16a34a', '#c026d3'];
    return $c[abs(crc32((string)$seed)) % count($c)];
}
function initials_of($name) {
    $w = preg_split('/\s+/', trim((string)$name));
    $i = '';
    foreach (array_slice($w, 0, 2) as $p) if (preg_match('/^./us', $p, $m)) $i .= $m[0];
    return strtoupper($i !== '' ? $i : '?');
}

/* =====================================================================
   CANDIDATES (job seekers an employer can swipe)
   ===================================================================== */
function candidates_for($d, $me) {
    $out = [];
    foreach ($d['users'] as $x) {
        if ((string)$x['id'] === (string)$me['id']) continue;
        if (user_role($x) !== 'work' || !profile_done($x)) continue;
        $out[] = $x;
    }
    return $out;
}
function cand_card($x) {
    $p = $x['profile'];
    return ['id' => $x['id'], 'name' => $x['name'], 'age' => (int)($p['age'] ?? 0), 'photo' => pic_src($x),
            'industries' => $p['industries'] ?? [], 'experience' => $p['experience'] ?? '', 'salary' => (int)($p['salary'] ?? 0),
            'location' => $p['location'] ?? '', 'qualification' => $p['qualification'] ?? '', 'emp_types' => $p['emp_types'] ?? []];
}

/* =====================================================================
   NOTIFICATIONS  (image, title, time, description)
   ===================================================================== */
function notifications_for($u, $d) {
    $role = user_role($u);
    $seen = (int)($u['notif_seen'] ?? 0);
    $out  = [];

    if ($role === 'work') {
        $p = $u['profile'] ?? [];
        foreach ($u['notifs'] ?? [] as $n) {                       // employer shortlisted me
            $emp = find_user($d, 'id', $n['from']);
            if (!$emp) continue;
            $out[] = ['img' => ['type' => 'initial', 'text' => $emp['name']],
                      'title' => $emp['name'] . ' shortlisted your profile',
                      'desc'  => 'They liked your profile (' . ($p['experience'] ?? 'experience') . ' in ' . ($p['industries'][0] ?? 'your field') . '). They may contact you soon on ' . $u['phone'] . '.',
                      'at' => (int)$n['at'], 'own' => false];
        }
        foreach ($u['invites'] ?? [] as $iv) {                      // company invited me
            $j = job_by_id($iv['job_id']);
            if (!$j) continue;
            $out[] = ['img' => ['type' => 'emoji', 'text' => $j['icon'], 'color' => $j['color']],
                      'title' => $j['company'] . ' invited you to apply',
                      'desc'  => $j['title'] . ' · ' . $j['location'] . ' · ' . salary_text($j),
                      'at' => (int)$iv['at'], 'own' => false];
        }
        foreach (array_slice(array_reverse($u['applied'] ?? []), 0, 4) as $a) {   // my applications
            $j = job_by_id($a['job_id']);
            if (!$j) continue;
            $out[] = ['img' => ['type' => 'emoji', 'text' => $j['icon'], 'color' => $j['color']],
                      'title' => 'Application sent',
                      'desc'  => 'You applied for ' . $j['title'] . ' at ' . $j['company'] . '.',
                      'at' => (int)$a['at'], 'own' => true];
        }
    } else {
        $dec = $u['cand_swipes'] ?? [];
        $new = [];
        foreach (candidates_for($d, $u) as $x) if (!isset($dec[$x['id']])) $new[] = $x;
        usort($new, fn($a, $b) => (int)($b['profile']['updated'] ?? 0) <=> (int)($a['profile']['updated'] ?? 0));
        foreach (array_slice($new, 0, 6) as $x) {                   // new candidates waiting
            $p = $x['profile'];
            $out[] = ['img' => ['type' => 'pic', 'url' => pic_src($x), 'text' => $x['name']],
                      'title' => 'New candidate: ' . $x['name'],
                      'desc'  => ($p['industries'][0] ?? '') . ' · ' . ($p['experience'] ?? '') . ' · ' . ($p['location'] ?? '') . ' · expects ₹' . number_format((int)($p['salary'] ?? 0)) . '/month',
                      'at' => (int)($p['updated'] ?? 0), 'own' => false];
        }
        $mine = [];
        foreach ($dec as $sid => $s) if (($s['d'] ?? '') === 'right') $mine[$sid] = (int)$s['at'];
        arsort($mine);
        foreach (array_slice($mine, 0, 4, true) as $sid => $at) {   // people I shortlisted
            $x = find_user($d, 'id', $sid);
            if (!$x) continue;
            $out[] = ['img' => ['type' => 'pic', 'url' => pic_src($x), 'text' => $x['name']],
                      'title' => 'You shortlisted ' . $x['name'],
                      'desc'  => 'Contact: ' . $x['phone'] . ' · ' . $x['email'],
                      'at' => $at, 'own' => true];
        }
    }
    $out = array_merge($out, extra_notifications($u, $d, $role));
    usort($out, fn($a, $b) => $b['at'] <=> $a['at']);
    $out = array_slice($out, 0, 20);
    foreach ($out as &$n) $n['unread'] = !$n['own'] && $n['at'] > $seen;
    unset($n);
    return $out;
}
function notif_img_html($img) {
    if ($img['type'] === 'pic' && !empty($img['url'])) return '<img class="nimg" src="' . e($img['url']) . '" alt="">';
    if ($img['type'] === 'emoji') return '<div class="nimg em" style="background:' . e($img['color']) . '">' . e($img['text']) . '</div>';
    return '<div class="nimg ph" style="background:' . e(avatar_color($img['text'])) . '">' . e(initials_of($img['text'])) . '</div>';
}

/* =====================================================================
   TOP BAR (greeting + bell with notification panel) and SEARCH BOX
   ===================================================================== */
function app_topbar($u, $d, $sub, $title) {
    $list   = notifications_for($u, $d);
    $unread = count(array_filter($list, fn($n) => $n['unread']));
    echo '<script>window.CSRF_TOKEN=' . json_encode(csrf()) . ';</script>';
    echo '<div class="topbar"><div class="hello">' . avatar_html($u) . '<div><div class="muted">' . e($sub) . '</div><h1>' . e($title) . '</h1></div></div>';
    echo '<div class="bellwrap"><button type="button" class="bell" id="bell" aria-label="Notifications">🔔'
       . ($unread ? '<b class="nbadge" id="bellBadge">' . ($unread > 9 ? '9+' : $unread) . '</b>' : '') . '</button>';
    echo '<div class="npanel" id="notifPanel"><div class="nhead"><b>Notifications</b>'
       . ($unread ? '<span>' . $unread . ' new</span>' : '') . '</div><div class="nlist">';
    if (!$list) echo '<div class="nempty">🔕<br>No notifications yet</div>';
    foreach ($list as $n) {
        echo '<div class="nitem' . ($n['unread'] ? ' unread' : '') . '">' . notif_img_html($n['img'])
           . '<div class="nbody"><div class="ntop"><b>' . e($n['title']) . '</b><span class="ntime" title="' . e(date('d M Y, h:i A', $n['at'])) . '">'
           . e(time_ago($n['at'])) . '</span></div><p>' . e($n['desc']) . '</p></div></div>';
    }
    echo '</div></div></div></div>';
}
function search_box($placeholder) {
    echo '<div class="searchbox"><div class="srow"><span class="sic">🔍</span>'
       . '<input type="search" id="q" placeholder="' . e($placeholder) . '" autocomplete="off">'
       . '<button type="button" class="fbtn" id="fbtn" aria-label="Filters">⚙️<i id="fdot"></i></button></div>'
       . '<div class="fpanel" id="fpanel"><label class="lbl">📍 Location</label>'
       . '<input type="text" id="loc" placeholder="City, e.g. Surat" autocomplete="off">'
       . '<label class="lbl">🏢 Industry</label><select id="ind"><option value="">All industries</option>';
    foreach (INDUSTRIES() as $ind) echo '<option>' . e($ind) . '</option>';
    echo '</select><button type="button" class="btn ghost sm" id="clearF" style="margin-top:12px">Clear filters</button></div>'
       . '<div class="resultbar" id="resultbar"></div></div>';
}

/* =====================================================================
   EMPLOYER DECISION on a candidate: 'right' (select) | 'left' (reject) | 'undo'
   (used by cswipe.php and shortlist.php)
   ===================================================================== */
function cand_decide(&$d, $uid, $sid, $dir) {
    $i = user_index($d, $uid);
    $j = user_index($d, $sid);
    if ($i === null || $j === null || $i === $j) return false;
    if (user_role($d['users'][$i]) !== 'hire') return false;
    if (user_role($d['users'][$j]) !== 'work' || !profile_done($d['users'][$j])) return false;

    $emp  = &$d['users'][$i];
    $seek = &$d['users'][$j];
    $key  = (int)$seek['id'];
    // drop any earlier notification from this employer; add a fresh one only when selecting
    $seek['notifs'] = array_values(array_filter($seek['notifs'] ?? [], fn($n) => (string)$n['from'] !== (string)$emp['id']));
    if ($dir === 'undo') {
        unset($emp['cand_swipes'][$key]);
    } else {
        $emp['cand_swipes'][$key] = ['d' => $dir, 'at' => time()];
        if ($dir === 'right') $seek['notifs'][] = ['from' => $emp['id'], 'at' => time()];
    }
    return true;
}

/* =====================================================================
   INTERVIEWS  (meeting id + link, scheduled by an employer for a candidate)
   ===================================================================== */
/* Video room provider. Free Jitsi works with no account. You can switch to your own Jitsi server. */
function MEET_BASE() { return 'https://meet.jit.si/'; }

function new_meeting_id() {                       // e.g. "k7m-4xqd-p9r"
    $c = 'abcdefghjkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) $s .= $c[random_int(0, strlen($c) - 1)];
    return substr($s, 0, 3) . '-' . substr($s, 3, 4) . '-' . substr($s, 7, 3);
}
function meeting_link($mid) { return MEET_BASE() . 'EktaInterview' . str_replace('-', '', $mid); }
function iv_end($iv) { return (int)$iv['start'] + (int)$iv['duration'] * 60; }

/* cancelled | live | soon (starts within 15 min) | upcoming | ended */
function iv_status($iv, $now = null) {
    $now = $now ?? time();
    if (($iv['status'] ?? '') === 'cancelled') return 'cancelled';
    if ($now >= iv_end($iv)) return 'ended';
    if ($now >= $iv['start']) return 'live';
    if ($now >= $iv['start'] - 900) return 'soon';
    return 'upcoming';
}
function iv_can_join($iv) {                        // 15 min before start until 1 hour after the end
    return ($iv['status'] ?? '') !== 'cancelled' && time() >= $iv['start'] - 900 && time() < iv_end($iv) + 3600;
}
function iv_day_key($iv) {                         // which tab: yesterday | live (today) | tomorrow | other
    $d = date('Y-m-d', $iv['start']);
    if ($d === date('Y-m-d')) return 'live';
    if ($d === date('Y-m-d', strtotime('-1 day'))) return 'yesterday';
    if ($d === date('Y-m-d', strtotime('+1 day'))) return 'tomorrow';
    return 'other';
}
function iv_date_text($iv) {
    $k = iv_day_key($iv);
    return $k === 'live' ? 'Today' : ($k === 'yesterday' ? 'Yesterday' : ($k === 'tomorrow' ? 'Tomorrow' : date('d M Y', $iv['start'])));
}
function iv_time_text($iv) { return date('g:i A', $iv['start']) . ' – ' . date('g:i A', iv_end($iv)); }

/* interviews that involve this user (as employer or candidate), earliest first */
function interviews_for($d, $uid) {
    $out = [];
    foreach ($d['interviews'] ?? [] as $iv)
        if ((string)$iv['employer_id'] === (string)$uid || (string)$iv['seeker_id'] === (string)$uid) $out[] = $iv;
    usort($out, fn($a, $b) => $a['start'] <=> $b['start']);
    return $out;
}
function find_interview_by_mid($d, $mid) {
    foreach ($d['interviews'] ?? [] as $iv) if ($iv['meeting_id'] === $mid) return $iv;
    return null;
}

/* employer's jobs + applicants */
function employer_jobs($d, $uid) {
    return array_values(array_filter($d['jobs'] ?? [], fn($j) => (string)$j['employer_id'] === (string)$uid));
}
function job_applicants($d, $jobId) {
    $out = [];
    foreach ($d['users'] as $x)
        foreach ($x['applied'] ?? [] as $a) if ($a['job_id'] === $jobId) { $out[] = [$x, (int)$a['at']]; break; }
    usort($out, fn($a, $b) => $b[1] <=> $a[1]);
    return $out;
}

/* extra notification items: applications (employer) and interviews (candidate) */
function extra_notifications($u, $d, $role) {
    $out = [];
    if ($role === 'hire') {
        $items = [];
        foreach (employer_jobs($d, $u['id']) as $j)
            foreach (job_applicants($d, $j['id']) as [$x, $at]) $items[] = [$x, $j, $at];
        usort($items, fn($a, $b) => $b[2] <=> $a[2]);
        foreach (array_slice($items, 0, 6) as [$x, $j, $at]) {
            $p = $x['profile'] ?? [];
            $out[] = ['img' => ['type' => 'pic', 'url' => pic_src($x), 'text' => $x['name']],
                      'title' => $x['name'] . ' applied for ' . $j['title'],
                      'desc'  => ($p['experience'] ?? '') . ' · ' . ($p['location'] ?? '') . ' · expects ₹' . number_format((int)($p['salary'] ?? 0)) . '/month',
                      'at' => $at, 'own' => false];
        }
    } else {
        foreach (interviews_for($d, $u['id']) as $iv) {
            if ((string)$iv['seeker_id'] !== (string)$u['id']) continue;
            if (iv_end($iv) < time() - 86400) continue;
            $emp = find_user($d, 'id', $iv['employer_id']);
            $who = $iv['company'] ?: ($emp['name'] ?? 'An employer');
            $cancel = ($iv['status'] ?? '') === 'cancelled';
            $out[] = ['img' => ['type' => 'initial', 'text' => $who],
                      'title' => $cancel ? 'Interview cancelled by ' . $who : 'Interview scheduled with ' . $who,
                      'desc'  => $iv['title'] . ' · ' . iv_date_text($iv) . ', ' . date('g:i A', $iv['start']) . ($cancel ? '' : ' · Meeting ID ' . $iv['meeting_id']),
                      'at' => (int)($iv['created_at'] ?? $iv['start']), 'own' => false];
        }
    }
    return $out;
}
