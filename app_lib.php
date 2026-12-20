<?php
/* =====================================================================
   REFERENCE LISTS  (Client Requirements, section 9)
   ===================================================================== */
function INDUSTRY_LIST() {
    return ['Consulting & Strategy', 'Design & Architecture', 'Education & Training', 'Engineering', 'Farming, Animal & Conservation',
            'Government & Defence', 'Healthcare & Medical', 'Hospitality & Tourism', 'Human Resources & Recruitment',
            'Information & Communication Technology', 'Insurance & Superannuation', 'Legal', 'Manufacturing', 'Transport & Logistics',
            'Marketing & Communications', 'Mining, Resources & Energy', 'Real Estate & Property', 'Retail & Consumer Products', 'Sales'];
}
/* industries come from the "industries" table (so they can be edited in phpMyAdmin); the built-in list is the fallback */
function INDUSTRIES() {
    static $list = null;
    if ($list !== null) return $list;
    try {
        $rows = db()->query('SELECT name FROM industries ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        $list = $rows ?: INDUSTRY_LIST();
    } catch (Throwable $x) { $list = INDUSTRY_LIST(); }
    return $list;
}
function SEEKER_EMP_TYPES()   { return ['Full time', 'Half time', 'Casual']; }
function EMPLOYER_EMP_TYPES() { return ['Full time', 'Part time', 'Internship']; }
function JOB_EMP_TYPES()      { return EMPLOYER_EMP_TYPES(); }
function JOB_TYPES()          { return ['Full time', 'Part time', 'Casual', 'Contract', 'Temporary', 'Internship', 'Volunteer', 'Other']; }
function WORKPLACES()         { return ['On-site', 'Hybrid', 'Remote']; }
function WORKPLACE_HELP()     { return ['On-site' => 'Employees come to work in person', 'Hybrid' => 'Employees work on-site and off-site', 'Remote' => 'Employees work off-site']; }
function LOOKING_FOR() {
    return ['Dog friendly', 'Work from home', 'Remote work', 'Parental leave', 'Upskilling', 'Learning & development', 'Flexible hours',
            'Growth opportunities', 'Travel', 'Staff discounts', 'Social events', 'Paid parking', 'Great culture', 'Woman CEO',
            'Start-up company', 'Established company', 'Small company', 'Large company', 'Gym membership'];
}
function QUALIFICATIONS() { return ['10th Pass', '12th Pass', 'ITI / Diploma', "Bachelor's Degree", "Master's Degree", 'PhD', 'Other']; }
function NATIONALITIES()  { return ['Indian', 'Nepali', 'Bangladeshi', 'Sri Lankan', 'Pakistani', 'American', 'British', 'Canadian',
                                    'Australian', 'Emirati', 'Singaporean', 'German', 'French', 'Other']; }
function money($n) { return CURRENCY . number_format((int)$n); }

/* =====================================================================
   UPLOADS  (images max 1 MB, PDFs max 5 MB; stored with random names in uploads/)
   ===================================================================== */
const MAX_IMAGE = 1048576;
const MAX_PDF   = 5242880;
function upload_dir() {
    $main = __DIR__ . '/uploads';
    if (!is_dir($main)) @mkdir($main, 0755);
    if (is_dir($main) && is_writable($main)) {
        if (!file_exists($main . '/.htaccess')) @file_put_contents($main . '/.htaccess', "Require all denied\n");
        return $main;
    }
    $tmp = sys_get_temp_dir() . "/hireswipe_uploads";   // fallback if folder is not writable
    if (!is_dir($tmp)) @mkdir($tmp, 0755);
    return $tmp;
}
/* returns [saved_name|null, error|null, original_name|null]. $label is shown in messages, $max is in bytes */
function save_upload($f, $exts, $label, $max = MAX_IMAGE) {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null, null];
    $mb = rtrim(rtrim(number_format($max / 1048576, 1), '0'), '.');
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > $max)
        return [null, "$label is too big (max $mb MB).", null];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, "$label upload failed. Please try again.", null];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true)) return [null, "$label must be " . strtoupper(implode(' or ', $exts)) . '.', null];
    $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 8);
    $ok = false;
    if ($ext === 'jpg' || $ext === 'jpeg') $ok = substr($head, 0, 3) === "\xFF\xD8\xFF";
    elseif ($ext === 'png') $ok = substr($head, 0, 8) === "\x89PNG\r\n\x1a\n";
    elseif ($ext === 'pdf') $ok = substr($head, 0, 4) === '%PDF';
    if ($ok && ($ext === 'jpg' || $ext === 'jpeg' || $ext === 'png')) $ok = @getimagesize($f['tmp_name']) !== false;          // really an image
    if ($ok && $ext === 'pdf' && class_exists('finfo')) $ok = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) === 'application/pdf';   // really a PDF
    if (!$ok) return [null, "$label file looks damaged or is the wrong type.", null];
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    $moved = is_uploaded_file($f['tmp_name']) ? @move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $name)
                                              : @copy($f['tmp_name'], upload_dir() . '/' . $name);       // copy() only for automated tests
    if (!$moved) return [null, "Could not save $label. The folder is not writable.", null];
    $orig = preg_replace('/[^A-Za-z0-9._ -]/', '', basename($f['name']));
    return [$name, null, $orig];
}
function remove_upload($name) { if ($name && preg_match('/^[a-f0-9]{20}\.\w+$/', $name)) @unlink(upload_dir() . '/' . $name); }
function file_size_text($bytes) { return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB'; }

/* =====================================================================
   ROLES
   A user can have a job seeker profile ('work') and an employer profile ('hire') under ONE account.
   $u['role'] is the role the person is using right now; has_work() / has_hire() say which profiles exist.
   ===================================================================== */
function profile_done($u) { return !empty($u['profile_done']); }
function has_work($u) { return !empty($u['profile_done']); }
function has_hire($u) { return !empty($u['employer_done']); }
function user_role($u) { return $u['role'] ?? (has_work($u) ? 'work' : null); }
function home_for($role) { return $role === 'hire' ? 'hire.php' : 'home.php'; }
/* where to send a user right after sign in (A4) */
function landing_role($u) {
    if (has_hire($u)) return 'hire';              // both profiles, or employer only -> employer Home
    if (has_work($u)) return 'work';
    return null;                                  // no profile yet -> role selection screen
}
/* use at the top of a page: only this role may open it. $gate=false lets a page open when the free trial has ended */
function require_role($want, $gate = true, $needProfile = true) {
    $u = current_user();
    $r = user_role($u);
    if ($r === null)  { header('Location: dashboard.php'); exit; }      // must choose first
    if ($r !== $want) { header('Location: ' . home_for($r)); exit; }
    if ($needProfile) {
        if ($want === 'work' && !has_work($u)) { header('Location: setup.php'); exit; }
        if ($want === 'hire' && !has_hire($u)) { header('Location: employer_setup.php'); exit; }
    }
    if ($gate) subscription_gate($u);
    return $u;
}

/* =====================================================================
   SUBSCRIPTION  (14-day free trial, then a paid plan; no real payment in Phase 1)
   ===================================================================== */
function user_subs($d, $uid) {
    $out = [];
    foreach ($d['subscriptions'] ?? [] as $s) if ((string)$s['user_id'] === (string)$uid) $out[] = $s;
    usort($out, fn($a, $b) => $b['end'] <=> $a['end']);
    return $out;
}
function current_sub($d, $uid) { $l = user_subs($d, $uid); return $l[0] ?? null; }
function sub_active($d, $uid) { $s = current_sub($d, $uid); return $s && $s['end'] > time(); }
function ensure_trial(&$d, $uid) {
    if (current_sub($d, $uid)) return;
    $d['subscriptions'][] = ['id' => 's' . bin2hex(random_bytes(5)), 'user_id' => (int)$uid, 'plan' => 'trial', 'start' => time(), 'end' => time() + TRIAL_DAYS * 86400];
}
function subscription_gate($u) {
    $d = db_load();
    if (!current_sub($d, $u['id'])) { db_update(fn(&$dd) => ensure_trial($dd, $u['id'])); return; }   // older accounts get their trial now
    if (!sub_active($d, $u['id'])) { header('Location: plans.php?expired=1'); exit; }
}
function sub_days_left($s) { return $s ? max(0, (int)ceil(($s['end'] - time()) / 86400)) : 0; }

/* =====================================================================
   JOBS  (jobs are posted by employers; a deleted job is only flagged, never removed)
   ===================================================================== */
function exp_text($v) {
    if (is_numeric($v)) return ((int)$v === 0) ? 'Fresher' : (int)$v . ((int)$v === 1 ? ' year' : ' years');
    return (string)$v;
}
function employer_of($d, $id) { $x = find_user($d, 'id', $id); return $x ? ($x['employer'] ?? []) : []; }
function logo_src($u) {
    $e = $u['employer'] ?? [];
    return empty($e['logo']) ? '' : 'file.php?t=logo&u=' . (int)$u['id'] . '&v=' . (int)($e['updated'] ?? 0);
}
/* every job a job seeker may still see (open, not deleted) */
function all_jobs($d = null) {
    $d = $d ?? db_load();
    $out = [];
    foreach (array_reverse($d['jobs'] ?? []) as $pj) {
        if (!empty($pj['deleted']) || ($pj['status'] ?? 'open') !== 'open') continue;
        $out[] = job_from_post($pj, $d);
    }
    return $out;
}
/* a posted job in the shape the cards use */
function job_from_post($pj, $d = null) {
    $d = $d ?? db_load();
    $emp = find_user($d, 'id', $pj['employer_id'] ?? 0);
    $ind = $pj['industry'] ?? (($emp['employer'] ?? [])['industry'] ?? '');
    $k = max(0, (int)array_search($ind, INDUSTRY_LIST(), true));
    $icons  = ['💼', '📐', '🎓', '⚙️', '🌾', '🏛️', '🩺', '🏨', '👥', '💻', '🛡️', '⚖️', '🏭', '🚚', '📣', '⛏️', '🏠', '🛍️', '📈'];
    $colors = ['#6a11cb', '#2575fc', '#5b21b6', '#4f46e5', '#2563eb', '#7c3aed', '#8b5cf6', '#0891b2', '#0ea5a4', '#1d4ed8'];
    $sal = isset($pj['salary']) ? (int)$pj['salary'] : (int)(($pj['min'] ?? 0) + ($pj['max'] ?? 0)) / 2;
    return ['id' => (string)$pj['id'], 'title' => $pj['title'], 'company' => $pj['company'], 'location' => $pj['location'],
            'type' => $pj['emp_type'] ?? '', 'job_type' => $pj['job_type'] ?? '', 'industry' => $ind,
            'salary' => (int)$sal, 'min' => (int)($pj['min'] ?? $sal), 'max' => (int)($pj['max'] ?? $sal),
            'exp' => exp_text($pj['exp_years'] ?? ($pj['exp'] ?? '')), 'icon' => $icons[$k % 19], 'color' => $colors[$k % 19],
            'desc' => $pj['desc'] ?? '', 'req' => $pj['req'] ?? [], 'employer_id' => $pj['employer_id'],
            'workplace' => $pj['workplace'] ?? '', 'lat' => $pj['lat'] ?? null, 'lng' => $pj['lng'] ?? null, 'posted' => $pj['created_at'] ?? 0,
            'deleted' => !empty($pj['deleted']), 'closed' => ($pj['status'] ?? 'open') !== 'open',
            'logo' => $emp ? logo_src($emp) : ''];
}
/* a job by id, deleted ones included (existing applications and interviews keep their history) */
function job_by_id($id, $d = null) {
    $d = $d ?? db_load();
    foreach ($d['jobs'] ?? [] as $pj) if ((string)$pj['id'] === (string)$id) return job_from_post($pj, $d);
    return null;
}
function salary_text($j) {
    $s = (int)($j['salary'] ?? 0);
    if (!$s && isset($j['min'])) $s = (int)$j['min'];
    return money($s) . ' / month';
}
function seeker_emp($p) { return $p['emp_type'] ?? (($p['emp_types'][0] ?? '')); }
function emp_same($a, $b) {         // Half time = Part time for matching purposes
    $n = fn($x) => str_replace(['Half time', 'Half-time', 'Part-time', 'Full-time'], ['Part time', 'Part time', 'Part time', 'Full time'], (string)$x);
    return $a !== '' && $n($a) === $n($b);
}
function match_score($job, $p) {
    $s = 40;
    if (in_array($job['industry'], $p['industries'] ?? [], true)) $s += 30;
    if (emp_same($job['type'], seeker_emp($p)))                   $s += 15;
    if (!empty($p['salary']) && $job['salary'] >= $p['salary'])   $s += 15;
    return min(99, $s);
}
function employer_jobs($d, $uid) {
    return array_values(array_filter($d['jobs'] ?? [], fn($j) => (string)$j['employer_id'] === (string)$uid && empty($j['deleted'])));
}

/* =====================================================================
   CANDIDATES (job seekers an employer can swipe or search)
   ===================================================================== */
function candidates_for($d, $me) {
    $out = [];
    foreach ($d['users'] as $x) {
        if ((string)$x['id'] === (string)$me['id']) continue;
        if (!has_work($x)) continue;
        $out[] = $x;
    }
    return $out;
}
function cand_card($x) {
    $p = $x['profile'];
    return ['id' => $x['id'], 'name' => $x['name'], 'age' => (int)($p['age'] ?? 0), 'photo' => pic_src($x),
            'industries' => $p['industries'] ?? [], 'experience' => exp_text($p['experience'] ?? ''), 'salary' => (int)($p['salary'] ?? 0),
            'location' => $p['location'] ?? '', 'qualification' => $p['qualification'] ?? '', 'emp_types' => array_values(array_filter([seeker_emp($p)]))];
}
