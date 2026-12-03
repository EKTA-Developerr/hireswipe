<?php
require 'config.php';
if (empty($_SESSION['user_id'])) { http_response_code(403); exit; }
$u = current_user();
$t = $_GET['t'] ?? '';
$p = $u['profile'] ?? [];

/* ?u=ID : look at ANOTHER user's file.
   - picture: any logged-in user may see a finished profile's picture
   - CV:      only an employer who SHORTLISTED (swiped right on) that candidate */
$target = $_GET['u'] ?? '';
if ($target !== '' && (string)$target !== (string)$u['id']) {
    $x = ctype_digit((string)$target) ? find_user(db_load(), 'id', $target) : null;
    if (!$x || user_role($x) !== 'work' || !profile_done($x)) { http_response_code(404); exit; }
    if ($t === 'cv' && (($u['cand_swipes'][$x['id']]['d'] ?? '') !== 'right')) { http_response_code(403); exit; }
    $p = $x['profile'];
}
$name = $t === 'pic' ? ($p['picture'] ?? '') : ($t === 'cv' ? ($p['cv'] ?? '') : '');
if (!preg_match('/^[a-f0-9]{20}\.(jpg|jpeg|png|webp|pdf|doc|docx)$/', $name)) { http_response_code(404); exit; }
$path = upload_dir() . '/' . $name;
if (!is_file($path)) { http_response_code(404); exit; }

$types = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf',
          'doc'=>'application/msword','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$ext = pathinfo($name, PATHINFO_EXTENSION);
header('Content-Type: ' . $types[$ext]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
header('Content-Length: ' . filesize($path));
if ($t === 'cv') {
    $dl = preg_replace('/[^A-Za-z0-9._ -]/', '', $p['cv_name'] ?? ('cv.' . $ext)) ?: ('cv.' . $ext);
    header('Content-Disposition: attachment; filename="' . $dl . '"');
}
readfile($path);
