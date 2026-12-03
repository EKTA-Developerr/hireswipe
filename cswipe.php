<?php
/* Employer swipes a candidate: dir = right (select) | left (reject) | undo */
require 'config.php';
header('Content-Type: application/json');

function out($ok, $code = 200) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }

if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) out(false, 403);
$sid = $_POST['id'] ?? '';
$dir = $_POST['dir'] ?? '';
if (!ctype_digit((string)$sid) || !in_array($dir, ['right', 'left', 'undo'], true)) out(false, 400);

$uid = $_SESSION['user_id'];
$ok = db_update(fn(&$d) => cand_decide($d, $uid, $sid, $dir));
out((bool)$ok);
