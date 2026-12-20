<?php
/* =====================================================================
   SMALL HELPERS
   ===================================================================== */
function new_id($prefix) { return $prefix . bin2hex(random_bytes(5)); }
function time_ago($ts) {
    $s = max(0, time() - (int)$ts);
    if ($s < 60)        return 'Just now';
    if ($s < 3600)      return floor($s / 60) . ' min ago';
    if ($s < 86400)     return floor($s / 3600) . ' hr ago';
    if ($s < 7 * 86400) { $n = (int)floor($s / 86400); return $n . ' day' . ($n > 1 ? 's' : '') . ' ago'; }
    return date('d M Y', (int)$ts);
}
/* picture URL of a job seeker (visible to logged-in users) */
function pic_src($u) {
    $p = $u['profile'] ?? [];
    return empty($p['picture']) ? '' : 'file.php?t=pic&u=' . (int)$u['id'] . '&v=' . (int)($p['updated'] ?? 0);
}
function avatar_color($seed) {
    $c = ['#6a11cb', '#2575fc', '#0ea5a4', '#4f46e5', '#2563eb', '#8b5cf6', '#16a34a', '#0891b2'];
    return $c[abs(crc32((string)$seed)) % count($c)];
}
function initials_of($name) {
    $w = preg_split('/\s+/', trim((string)$name));
    $i = '';
    foreach (array_slice($w, 0, 2) as $p) if (preg_match('/^./us', $p, $m)) $i .= $m[0];
    return strtoupper($i !== '' ? $i : '?');
}
/* the current role decides which picture is shown: employer = logo, job seeker = profile picture */
function avatar_html($u, $cls = 'avatar') {
    if (user_role($u) === 'hire' && !empty(($u['employer'] ?? [])['logo']))
        return '<img class="' . $cls . '" src="' . e(logo_src($u)) . '" alt="">';
    if (user_role($u) !== 'hire' && !empty(($u['profile'] ?? [])['picture']))
        return '<img class="' . $cls . '" src="file.php?t=pic&v=' . (int)($u['profile']['updated'] ?? 0) . '" alt="">';
    $nm = user_role($u) === 'hire' ? (($u['employer']['company'] ?? '') ?: $u['name']) : $u['name'];
    return '<div class="' . $cls . ' ph">' . e(strtoupper(substr($nm, 0, 1))) . '</div>';
}
function display_name($u) {
    return user_role($u) === 'hire' ? (($u['employer']['company'] ?? '') ?: $u['name']) : $u['name'];
}

/* =====================================================================
   NOTIFICATIONS  (stored records; each person can switch kinds on/off)
   ===================================================================== */
function NOTIF_OPTIONS() {
    return [
        'work' => ['relevant' => 'Relevant job notifications', 'match' => 'Match found', 'invitation' => 'Invitation notifications',
                   'meeting' => 'Meeting notifications', 'meeting_reminder' => 'Meeting reminders', 'invite_reminder' => 'Pending invitation reminders'],
        'hire' => ['applied' => 'Someone applied to my job', 'match' => 'Match found', 'meeting' => 'Meeting notifications',
                   'meeting_reminder' => 'Meeting reminders', 'applicant_reminder' => 'Pending applicants reminders'],
        'both' => ['promo' => 'Promotional notifications', 'renewal' => 'Plan renewal reminders'],
    ];
}
/* which switch controls which kind of notification */
function notif_switch($role, $type) {
    $map = ['invite_response' => 'applied', 'shortlist' => 'invitation'];
    $k = $map[$type] ?? $type;
    foreach ([$role, 'both'] as $grp) if (isset(NOTIF_OPTIONS()[$grp][$k])) return [$grp, $k];
    return [$role, $k];
}
function notif_enabled($u, $role, $type) {
    if (($u['push_all'] ?? true) === false) return false;                    // master switch (J4)
    [$grp, $k] = notif_switch($role, $type);
    return ($u['notif_settings'][$grp][$k] ?? true) !== false;
}
/* add a notification for $uid (acting in $role) unless that person switched it off. $key stops duplicates */
function notify(&$d, $uid, $role, $type, $title, $msg, $img = null, $key = null) {
    $i = user_index($d, $uid);
    if ($i === null || !notif_enabled($d['users'][$i], $role, $type)) return false;
    if ($key !== null) foreach ($d['notifications'] ?? [] as $n) if (($n['key'] ?? '') === $key && (string)$n['user_id'] === (string)$uid) return false;
    $d['notifications'][] = ['id' => new_id('n'), 'user_id' => (int)$uid, 'role' => $role, 'type' => $type, 'title' => $title, 'message' => $msg,
                             'img' => $img ?: ['type' => 'initial', 'text' => $title], 'read' => false, 'at' => time(), 'key' => $key];
    return true;
}
function notif_img_for_user($x, $asCompany = false) {
    if ($asCompany) {
        $e = $x['employer'] ?? [];
        $nm = ($e['company'] ?? '') ?: $x['name'];
        return !empty($e['logo']) ? ['type' => 'pic', 'url' => logo_src($x), 'text' => $nm] : ['type' => 'initial', 'text' => $nm];
    }
    return pic_src($x) ? ['type' => 'pic', 'url' => pic_src($x), 'text' => $x['name']] : ['type' => 'initial', 'text' => $x['name']];
}
function notifications_for($u, $d) {
    $role = user_role($u);
    $out = [];
    foreach ($d['notifications'] ?? [] as $n) {
        if ((string)$n['user_id'] !== (string)$u['id'] || $n['role'] !== $role) continue;
        $out[] = ['img' => $n['img'], 'title' => $n['title'], 'desc' => $n['message'], 'at' => (int)$n['at'], 'own' => false, 'unread' => empty($n['read'])];
    }
    usort($out, fn($a, $b) => $b['at'] <=> $a['at']);
    return array_slice($out, 0, 30);
}
/* reminders (meeting soon, pending invitations / applicants, plan ending). Returns the list to add; the caller saves it. */
function collect_reminders($d, $u) {
    $role = user_role($u); $uid = $u['id']; $out = [];
    $have = [];
    foreach ($d['notifications'] ?? [] as $n) if ((string)$n['user_id'] === (string)$uid && !empty($n['key'])) $have[$n['key']] = true;
    $add = function ($type, $title, $msg, $key) use (&$out, $have, $role) { if (!isset($have[$key])) $out[] = [$role, $type, $title, $msg, $key]; };
    foreach (interviews_for($d, $uid) as $iv) {
        if (empty($iv['auto']) && ($iv['status'] ?? '') !== 'cancelled' && $iv['start'] > time() && $iv['start'] < time() + 3600)
            $add('meeting_reminder', 'Interview starts soon', ($iv['title'] ?? 'Interview') . ' at ' . date('g:i A', $iv['start']) . '. Meeting ID ' . $iv['meeting_id'], 'mr_' . $iv['id'] . '_' . $role);
    }
    if ($role === 'work') {
        foreach ($d['invitations'] ?? [] as $v) {
            if ((string)$v['seeker_id'] !== (string)$uid || $v['status'] !== 'pending' || $v['created_at'] > time() - 86400) continue;
            $j = job_by_id($v['job_id'], $d);
            if ($j && !$j['deleted']) $add('invite_reminder', 'Invitation waiting for you', $j['company'] . ' invited you to apply for ' . $j['title'] . '. Accept or decline it.', 'ir_' . $v['id']);
        }
    } else {
        foreach ($d['applications'] ?? [] as $a) {
            if ((string)$a['employer_id'] !== (string)$uid || empty($a['applied']) || !empty($a['employer_interested']) || ($a['applied_at'] ?? $a['created_at']) > time() - 86400) continue;
            $x = find_user($d, 'id', $a['seeker_id']); $j = job_by_id($a['job_id'], $d);
            if ($x && $j && !$j['deleted']) $add('applicant_reminder', 'Applicant waiting for your reply', $x['name'] . ' applied for ' . $j['title'] . '. Show interest to start an interview.', 'ar_' . $a['id']);
        }
    }
    $s = current_sub($d, $uid);
    if ($s && $s['end'] > time() && $s['end'] < time() + 3 * 86400)
        $add('renewal', $s['plan'] === 'trial' ? 'Your free trial ends soon' : 'Your plan ends soon', 'Choose a plan on the Update plan page so you do not lose access.', 'rn_' . $s['id']);
    return $out;
}

/* =====================================================================
   APPLICATIONS, INTEREST AND MATCHES
   "Interested" = right swipe. "Applied" = the job seeker formally applied. A MATCH = both sides interested in the same job.
   ===================================================================== */
function app_index($d, $jobId, $sid) {
    foreach ($d['applications'] ?? [] as $i => $a) if ((string)$a['job_id'] === (string)$jobId && (string)$a['seeker_id'] === (string)$sid) return $i;
    return null;
}
function app_get(&$d, $job, $sid) {
    $i = app_index($d, $job['id'], $sid);
    if ($i !== null) return $i;
    $d['applications'][] = ['id' => new_id('a'), 'job_id' => $job['id'], 'employer_id' => (int)$job['employer_id'], 'seeker_id' => (int)$sid,
                            'applied' => false, 'seeker_interested' => false, 'employer_interested' => false, 'video_link' => null,
                            'created_at' => time(), 'updated_at' => time()];
    return array_key_last($d['applications']);
}
function has_applied($d, $uid, $jobId) {
    $i = app_index($d, $jobId, $uid);
    return $i !== null && !empty($d['applications'][$i]['applied']);
}
function invitation_for($d, $jobId, $sid) {
    foreach ($d['invitations'] ?? [] as $i => $v) if ((string)$v['job_id'] === (string)$jobId && (string)$v['seeker_id'] === (string)$sid) return $i;
    return null;
}
/* job seeker swipes a job: dir = right (interested) | left (not interested) */
function seeker_swipe(&$d, $sid, $job, $dir) {
    $u = user_index($d, $sid);
    if ($u === null || !has_work($d['users'][$u])) return false;
    if ($dir === 'left') { $d['users'][$u]['swipes'][$job['id']] = 'left'; return true; }
    $d['users'][$u]['swipes'][$job['id']] = 'right';
    $a = app_get($d, $job, $sid);
    $d['applications'][$a]['seeker_interested'] = true;
    $d['applications'][$a]['updated_at'] = time();
    // tell the employer a candidate showed interest in their job (once per candidate and job)
    notify($d, $job['employer_id'], 'hire', 'applied', $d['users'][$u]['name'] . ' is interested in ' . $job['title'],
        exp_text($d['users'][$u]['profile']['experience'] ?? '') . ' · ' . ($d['users'][$u]['profile']['location'] ?? '') . ' · expects ' . money($d['users'][$u]['profile']['salary'] ?? 0) . '/month',
        notif_img_for_user($d['users'][$u]), 'interest:' . $job['id'] . ':' . $sid);
    try_match($d, $job['employer_id'], $sid, $job['id']);
    return true;
}
/* job seeker applies (More jobs for you, or accepting an invitation) */
function seeker_apply(&$d, $sid, $job, $via = 'more') {
    $u = user_index($d, $sid);
    if ($u === null || !has_work($d['users'][$u]) || !empty($job['deleted'])) return false;
    $d['users'][$u]['swipes'][$job['id']] = 'right';
    $a = app_get($d, $job, $sid);
    $first = empty($d['applications'][$a]['applied']);
    $d['applications'][$a]['applied'] = true;
    $d['applications'][$a]['seeker_interested'] = true;
    $d['applications'][$a]['applied_at'] = $d['applications'][$a]['applied_at'] ?? time();
    $d['applications'][$a]['updated_at'] = time();
    $vi = invitation_for($d, $job['id'], $sid);
    if ($vi !== null && $d['invitations'][$vi]['status'] === 'pending') { $d['invitations'][$vi]['status'] = 'accepted'; $d['invitations'][$vi]['updated_at'] = time(); }
    if ($first) notify($d, $job['employer_id'], 'hire', 'applied', $d['users'][$u]['name'] . ' applied for ' . $job['title'],
        exp_text($d['users'][$u]['profile']['experience'] ?? '') . ' · ' . ($d['users'][$u]['profile']['location'] ?? '') . ' · expects ' . money($d['users'][$u]['profile']['salary'] ?? 0) . '/month',
        notif_img_for_user($d['users'][$u]));
    try_match($d, $job['employer_id'], $sid, $job['id'], $via === 'invitation' ? 'invitation' : 'match');
    return true;
}
/* employer shows interest in someone who applied */
function employer_show_interest(&$d, $eid, $sid, $jobId) {
    $job = job_by_id($jobId, $d);
    if (!$job || (string)$job['employer_id'] !== (string)$eid || $job['deleted']) return false;
    $a = app_index($d, $jobId, $sid);
    if ($a === null || empty($d['applications'][$a]['applied'])) return false;
    $d['applications'][$a]['employer_interested'] = true;
    $d['applications'][$a]['updated_at'] = time();
    try_match($d, $eid, $sid, $jobId);
    return true;
}
/* when both sides are interested in a job, create the interview (with a video link) */
function try_match(&$d, $eid, $sid, $jobId, $via = 'match') {
    $a = app_index($d, $jobId, $sid);
    $job = job_by_id($jobId, $d);
    if ($a === null || !$job || $job['deleted']) return null;
    $app = $d['applications'][$a];
    if (empty($app['seeker_interested']) && empty($app['applied'])) return null;
    $ei = user_index($d, $eid);
    $vi = invitation_for($d, $jobId, $sid);
    $employerYes = !empty($app['employer_interested'])
        || (($d['users'][$ei]['cand_swipes'][(int)$sid]['d'] ?? '') === 'right')
        || ($vi !== null && $d['invitations'][$vi]['status'] !== 'declined');
    if (!$employerYes) return null;
    return create_interview($d, $eid, $sid, $job, $via);
}
function create_interview(&$d, $eid, $sid, $job, $via = 'match') {
    foreach ($d['interviews'] ?? [] as $iv)
        if ((string)$iv['employer_id'] === (string)$eid && (string)$iv['seeker_id'] === (string)$sid && ($iv['job_id'] ?? null) === $job['id'] && ($iv['status'] ?? '') !== 'cancelled') return $iv;
    do { $mid = new_meeting_id(); } while (find_interview_by_mid($d, $mid));
    $iv = ['id' => new_id('i'), 'meeting_id' => $mid, 'employer_id' => (int)$eid, 'seeker_id' => (int)$sid, 'job_id' => $job['id'],
           'title' => $job['title'], 'company' => $job['company'], 'start' => time(), 'duration' => 0, 'notes' => '', 'status' => 'scheduled',
           'auto' => true, 'unscheduled' => true, 'via' => $via, 'created_at' => time()];   // waits until the employer picks a date and time
    $d['interviews'][] = $iv;
    $a = app_index($d, $job['id'], $sid);
    if ($a !== null) $d['applications'][$a]['video_link'] = meeting_link($mid);
    $ei = user_index($d, $eid); $si = user_index($d, $sid);
    if ($ei === null || $si === null) return $iv;
    $emp = $d['users'][$ei]; $seek = $d['users'][$si];
    $type = $via === 'match' ? 'match' : 'meeting';
    notify($d, $sid, 'work', $type, $via === 'match' ? "It's a match with " . $job['company'] : 'Interview scheduled with ' . $job['company'],
        $job['title'] . ' · Waiting for ' . $job['company'] . ' to set the interview date and time. You will be notified.', notif_img_for_user($emp, true));
    notify($d, $eid, 'hire', $type, $via === 'match' ? "It's a match with " . $seek['name'] : 'Interview scheduled with ' . $seek['name'],
        $job['title'] . ' · Open the Interview tab and choose a date and time for the interview.', notif_img_for_user($seek));
    return $iv;
}
/* employer invites a candidate to one of their jobs: 'ok' | 'dup' | 'applied' | 'bad' */
function invite_candidate(&$d, $eid, $sid, $jobId) {
    $job = job_by_id($jobId, $d);
    $si = user_index($d, $sid);
    if (!$job || $job['deleted'] || $job['closed'] || (string)$job['employer_id'] !== (string)$eid || $si === null || !has_work($d['users'][$si])) return 'bad';
    if (invitation_for($d, $jobId, $sid) !== null) return 'dup';                         // never invite the same person to the same job twice
    if (has_applied($d, $sid, $jobId)) return 'applied';
    $d['invitations'][] = ['id' => new_id('v'), 'employer_id' => (int)$eid, 'seeker_id' => (int)$sid, 'job_id' => $jobId, 'status' => 'pending', 'created_at' => time(), 'updated_at' => time()];
    $ei = user_index($d, $eid);
    notify($d, $sid, 'work', 'invitation', $job['company'] . ' invited you to apply', $job['title'] . ' · ' . $job['location'] . ' · ' . salary_text($job), notif_img_for_user($d['users'][$ei], true));
    return 'ok';
}
/* job seeker answers an invitation (accept = apply + interview) */
function invitation_respond(&$d, $sid, $invId, $accept) {
    foreach ($d['invitations'] ?? [] as $i => $v) {
        if ($v['id'] !== $invId || (string)$v['seeker_id'] !== (string)$sid || $v['status'] !== 'pending') continue;
        $job = job_by_id($v['job_id'], $d);
        if (!$job || $job['deleted']) { $d['invitations'][$i]['status'] = 'declined'; return false; }
        if ($accept) { $d['invitations'][$i]['status'] = 'accepted'; $d['invitations'][$i]['updated_at'] = time(); seeker_apply($d, $sid, $job, 'invitation'); }
        else {
            $d['invitations'][$i]['status'] = 'declined'; $d['invitations'][$i]['updated_at'] = time();
            $ui = user_index($d, $sid); $d['users'][$ui]['swipes'][$job['id']] = 'left';
            notify($d, $v['employer_id'], 'hire', 'invite_response', $d['users'][$ui]['name'] . ' declined your invitation', $job['title'], notif_img_for_user($d['users'][$ui]));
        }
        return true;
    }
    return false;
}
/* EMPLOYER DECISION on a candidate card: 'right' (interested) | 'left' (reject) | 'undo' */
function cand_decide(&$d, $uid, $sid, $dir) {
    $i = user_index($d, $uid);
    $j = user_index($d, $sid);
    if ($i === null || $j === null || $i === $j) return false;
    if (!has_hire($d['users'][$i]) || !has_work($d['users'][$j])) return false;
    $key = (int)$d['users'][$j]['id'];
    if ($dir === 'undo') { unset($d['users'][$i]['cand_swipes'][$key]); return true; }
    $d['users'][$i]['cand_swipes'][$key] = ['d' => $dir, 'at' => time()];
    if ($dir !== 'right') return true;
    $emp = $d['users'][$i];
    $matched = false;
    foreach ($d['applications'] ?? [] as $a) {                                    // did this person already show interest in one of my jobs?
        if ((string)$a['employer_id'] !== (string)$uid || (string)$a['seeker_id'] !== (string)$sid) continue;
        if (try_match($d, $uid, $sid, $a['job_id'])) $matched = true;
    }
    if (!$matched) notify($d, $sid, 'work', 'shortlist', display_name(['role' => 'hire'] + $emp) . ' is interested in your profile',
        'They may invite you to apply or contact you soon.', notif_img_for_user($emp, true), 'sl_' . $uid . '_' . $sid);
    return true;
}

/* =====================================================================
   INTERVIEWS  (meeting id + link; created automatically on a match / accepted invitation, or scheduled by hand)
   ===================================================================== */
/* Video room provider. Free Jitsi works with no account. You can switch to your own Jitsi server. */
function MEET_BASE() { return 'https://meet.jit.si/'; }
function new_meeting_id() {                       // e.g. "k7m-4xqd-p9r"
    $c = 'abcdefghjkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) $s .= $c[random_int(0, strlen($c) - 1)];
    return substr($s, 0, 3) . '-' . substr($s, 3, 4) . '-' . substr($s, 7, 3);
}
function meeting_link($mid) { return MEET_BASE() . 'HireSwipeInterview' . str_replace('-', '', $mid); }
function iv_end($iv) { return (int)$iv['start'] + (int)$iv['duration'] * 60; }
/* cancelled | open (created automatically, join any time) | live | soon (starts within 15 min) | upcoming | ended */
function iv_status($iv, $now = null) {
    $now = $now ?? time();
    if (($iv['status'] ?? '') === 'cancelled') return 'cancelled';
    if (!empty($iv['unscheduled'])) return 'awaiting';
    if (!empty($iv['auto'])) return 'open';
    if ($now >= iv_end($iv)) return 'ended';
    if ($now >= $iv['start']) return 'live';
    if ($now >= $iv['start'] - 900) return 'soon';
    return 'upcoming';
}
function iv_can_join($iv) {                        // automatic ones: always; scheduled ones: 15 min before start until 1 hour after the end
    if (($iv['status'] ?? '') === 'cancelled') return false;
    if (!empty($iv['unscheduled'])) return false;
    if (!empty($iv['auto'])) return true;
    return time() >= $iv['start'] - 900 && time() < iv_end($iv) + 3600;
}
function iv_day_key($iv) {                         // which tab: yesterday | live (today) | tomorrow | other
    if (!empty($iv['auto']) || !empty($iv['unscheduled'])) return 'live';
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
function interviews_for($d, $uid) {
    $out = [];
    foreach ($d['interviews'] ?? [] as $iv)
        if ((string)$iv['employer_id'] === (string)$uid || (string)$iv['seeker_id'] === (string)$uid) $out[] = $iv;
    usort($out, fn($a, $b) => $b['start'] <=> $a['start']);
    return $out;
}
function find_interview_by_mid($d, $mid) {
    foreach ($d['interviews'] ?? [] as $iv) if ($iv['meeting_id'] === $mid) return $iv;
    return null;
}
/* people who applied to one of this employer's jobs: [user, time] (newest first) */
function job_applicants($d, $jobId) {
    $out = [];
    foreach ($d['applications'] ?? [] as $a) {
        if ((string)$a['job_id'] !== (string)$jobId || empty($a['applied'])) continue;
        $x = find_user($d, 'id', $a['seeker_id']);
        if ($x && has_work($x)) $out[] = [$x, (int)($a['applied_at'] ?? $a['created_at']), $a];
    }
    usort($out, fn($a, $b) => $b[1] <=> $a[1]);
    return $out;
}
/* may this employer open this job seeker's CV? (shortlisted, applied, invited or interviewing) */
function employer_can_see_cv($d, $eid, $sid) {
    $e = find_user($d, 'id', $eid);
    if (($e['cand_swipes'][(int)$sid]['d'] ?? '') === 'right') return true;
    foreach ($d['applications'] ?? [] as $a) if ((string)$a['employer_id'] === (string)$eid && (string)$a['seeker_id'] === (string)$sid && !empty($a['applied'])) return true;
    foreach ($d['invitations'] ?? [] as $v) if ((string)$v['employer_id'] === (string)$eid && (string)$v['seeker_id'] === (string)$sid) return true;
    foreach ($d['interviews'] ?? [] as $iv) if ((string)$iv['employer_id'] === (string)$eid && (string)$iv['seeker_id'] === (string)$sid) return true;
    return false;
}

/* =====================================================================
   APP LAYOUT (after login)
   ===================================================================== */
function app_head($title) {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#5b21b6"><meta name="mobile-web-app-capable" content="yes">'
       . '<title>' . e($title) . '</title><link rel="stylesheet" href="style.css?v=' . (int)@filemtime(__DIR__ . '/style.css') . '"></head><body class="app"><div class="app-wrap">';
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
        echo '<nav class="tabbar"><div class="sb-brand"><span class="sb-logo">🤝</span><b>HireSwipe</b></div>';
        foreach ($items as $k => $it) {
            echo '<a href="' . $it[0] . '" class="' . ($active === $k ? 'on' : '') . '"><span class="ic">' . $it[1] . '</span>' . $it[2];
            if ($k === 'apply' && $badge > 0) echo '<b class="dot">' . (int)$badge . '</b>';
            echo '</a>';
        }
        echo '<div class="sb-user">' . avatar_html($me, 'avatar sb-av') . '<div><b>' . e(display_name($me)) . '</b><small>'
           . ($role === 'hire' ? 'Employer' : 'Job seeker') . '</small></div></div>'
           . '<a class="sb-out" href="logout.php"><span class="ic">🚪</span>Logout</a>';
        echo '</nav>';
    }
    echo '<script src="ui.js"></script></body></html>';
}
/* number shown on the Apply tab: invitations waiting for the job seeker */
function pending_invites($d, $uid) {
    $n = 0;
    foreach ($d['invitations'] ?? [] as $v) {
        if ((string)$v['seeker_id'] !== (string)$uid || $v['status'] !== 'pending') continue;
        $j = job_by_id($v['job_id'], $d);
        if ($j && !$j['deleted'] && !$j['closed']) $n++;
    }
    return $n;
}
function notif_img_html($img) {
    if ($img['type'] === 'pic' && !empty($img['url'])) return '<img class="nimg" src="' . e($img['url']) . '" alt="">';
    if ($img['type'] === 'emoji') return '<div class="nimg em" style="background:' . e($img['color'] ?? '#6a11cb') . '">' . e($img['text']) . '</div>';
    return '<div class="nimg ph" style="background:' . e(avatar_color($img['text'] ?? '')) . '">' . e(initials_of($img['text'] ?? '')) . '</div>';
}
/* TOP BAR: greeting + bell with notification panel */
function app_topbar($u, $d, $sub, $title) {
    $new = collect_reminders($d, $u);                                  // meeting / pending / plan reminders are created when the page opens
    if ($new) {
        $uid = $u['id'];
        db_update(function (&$dd) use ($uid, $new) { foreach ($new as [$role, $type, $t, $m, $k]) notify($dd, $uid, $role, $type, $t, $m, ['type' => 'emoji', 'text' => '⏰', 'color' => '#f59e0b'], $k); });
        $d = db_load();
    }
    $list   = notifications_for($u, $d);
    $unread = count(array_filter($list, fn($n) => $n['unread']));
    echo '<script>window.CSRF_TOKEN=' . json_encode(csrf()) . ';</script>';
    echo '<div class="topbar"><div class="hello">' . avatar_html($u) . '<div><div class="muted">' . e($sub) . '</div><h1>' . e($title) . '</h1></div></div>';
    echo '<div class="bellwrap"><button type="button" class="bell" id="bell" aria-label="Notifications">🔔'
       . ($unread ? '<b class="nbadge" id="bellBadge">' . ($unread > 9 ? '9+' : $unread) . '</b>' : '') . '</button>';
    echo '<div class="npanel" id="notifPanel"><div class="nhead"><b>Notifications</b>'
       . ($unread ? '<span>' . $unread . ' new</span>' : '') . '<a class="ngear" href="notify_settings.php" aria-label="Notification settings">⚙️</a></div><div class="nlist">';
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
