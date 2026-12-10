<?php
/* Employer swipes a candidate: dir = right (interested) | left (reject) | undo */
require 'config.php';
header('Content-Type: application/json');

function out($ok, $code = 200, $extra = []) { http_response_code($code); echo json_encode(['ok' => $ok] + $extra); exit; }

if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) out(false, 403);
$sid = $_POST['id'] ?? '';
$dir = $_POST['dir'] ?? '';
if (!ctype_digit((string)$sid) || !in_array($dir, ['right', 'left', 'undo'], true)) out(false, 400);

$uid = $_SESSION['user_id'];
$matched = false;
$ok = db_update(function (&$d) use ($uid, $sid, $dir, &$matched) {
    $before = count($d['interviews'] ?? []);
    $r = cand_decide($d, $uid, $sid, $dir);
    $matched = count($d['interviews'] ?? []) > $before;
    return $r;
});
out((bool)$ok, 200, ['match' => $matched]);
