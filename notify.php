<?php
/* Marks all notifications as read (called when the bell is opened) */
require 'config.php';
header('Content-Type: application/json');
if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) { http_response_code(403); echo '{"ok":false}'; exit; }
$uid = $_SESSION['user_id'];
db_update(function (&$d) use ($uid) {
    $i = user_index($d, $uid);
    if ($i !== null) $d['users'][$i]['notif_seen'] = time();
});
echo '{"ok":true}';
