<?php
require 'config.php';
header('Content-Type: application/json');

function out($ok, $code = 200) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }

if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) out(false, 403);
$job = job_by_id($_POST['job_id'] ?? '');
$dir = $_POST['dir'] ?? '';
if (!$job || !in_array($dir, ['right', 'left'], true)) out(false, 400);

$uid = $_SESSION['user_id'];
$done = db_update(function (&$d) use ($uid, $job, $dir) {
    $i = user_index($d, $uid);
    if ($i === null) return false;
    $u = &$d['users'][$i];
    if ($dir === 'right') apply_to($u, $job['id'], 'swipe');
    else $u['swipes'][$job['id']] = 'left';
    return true;
});
out($done);
