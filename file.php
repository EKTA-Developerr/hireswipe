<?php
/* Serves uploaded files after checking who is asking.
   t=pic    job seeker picture (any signed-in user)      t=logo  company logo (any signed-in user)
   t=cv     CV: the owner, or an employer who shortlisted / was applied to / invited / interviews that person
   t=ticket&i=N  ticket PDF: same rule as the CV */
require 'config.php';
if (empty($_SESSION['user_id'])) { http_response_code(403); exit; }
$me = current_user();
$t = $_GET['t'] ?? '';
$target = $_GET['u'] ?? '';
$x = $me;
if ($target !== '' && (string)$target !== (string)$me['id']) {
    $d = db_load();
    $x = ctype_digit((string)$target) ? find_user($d, 'id', $target) : null;
    if (!$x) { http_response_code(404); exit; }
    if (($t === 'cv' || $t === 'ticket') && !(has_hire($me) && employer_can_see_cv($d, $me['id'], $x['id']))) { http_response_code(403); exit; }
}
$name = '';
if ($t === 'pic' && has_work($x))        $name = $x['profile']['picture'] ?? '';
elseif ($t === 'logo' && has_hire($x))   $name = $x['employer']['logo'] ?? '';
elseif ($t === 'cv' && has_work($x))     $name = $x['profile']['cv'] ?? '';
elseif ($t === 'ticket' && has_work($x)) $name = ($x['profile']['tickets'][(int)($_GET['i'] ?? -1)] ?? [])['file'] ?? '';
if (!preg_match('/^[a-f0-9]{20}\.(jpg|jpeg|png|webp|pdf|doc|docx)$/', (string)$name)) { http_response_code(404); exit; }
$path = upload_dir() . '/' . $name;
if (!is_file($path)) { http_response_code(404); exit; }

$types = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf',
          'doc'=>'application/msword','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$ext = pathinfo($name, PATHINFO_EXTENSION);
header('Content-Type: ' . $types[$ext]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
header('Content-Length: ' . filesize($path));
if ($t === 'cv' || $t === 'ticket') {
    $orig = $t === 'cv' ? ($x['profile']['cv_name'] ?? '') : (($x['profile']['tickets'][(int)$_GET['i']] ?? [])['file_name'] ?? '');
    $dl = preg_replace('/[^A-Za-z0-9._ -]/', '', $orig) ?: ($t . '.' . $ext);
    header('Content-Disposition: attachment; filename="' . $dl . '"');
}
readfile($path);
