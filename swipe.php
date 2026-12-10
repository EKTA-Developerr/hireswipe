<?php
/* Job seeker swipes a job card: right = interested, left = not interested */
require 'config.php';
header('Content-Type: application/json');

function out($ok, $code = 200, $extra = []) { http_response_code($code); echo json_encode(['ok' => $ok] + $extra); exit; }

if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) out(false, 403);
$job = job_by_id($_POST['job_id'] ?? '');
$dir = $_POST['dir'] ?? '';
if (!$job || !empty($job['deleted']) || !in_array($dir, ['right', 'left'], true)) out(false, 400);

$uid = $_SESSION['user_id'];
$matched = false;
$done = db_update(function (&$d) use ($uid, $job, $dir, &$matched) {
    if (!seeker_swipe($d, $uid, $job, $dir)) return false;
    foreach ($d['interviews'] as $iv)
        if ((string)$iv['seeker_id'] === (string)$uid && ($iv['job_id'] ?? '') === $job['id'] && ($iv['status'] ?? '') !== 'cancelled' && time() - $iv['created_at'] < 5) $matched = true;
    return true;
});
out($done, 200, ['match' => $matched]);
