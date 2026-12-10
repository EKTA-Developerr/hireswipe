<?php
/* Replace the profile picture / company logo, or the CV, from the Profile page (client doc K2, K4) */
require 'config.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) { header('Location: dashboard.php'); exit; }
$u = current_user();
$act = $_POST['action'] ?? '';
$uid = $u['id'];
$isEmp = user_role($u) === 'hire';
$back = $isEmp ? 'account.php' : 'profile.php';

if ($act === 'pic' && ($isEmp ? has_hire($u) : has_work($u))) {
    [$name, $err] = save_upload($_FILES['picture'] ?? null, ['jpg', 'jpeg', 'png'], $isEmp ? 'Logo' : 'Picture', MAX_IMAGE);
    if ($err || !$name) { flash_set('!' . ($err ?: ($isEmp ? 'Upload your logo.' : 'Upload your picture.'))); header('Location: ' . $back); exit; }
    $oldFile = null;
    db_update(function (&$d) use ($uid, $isEmp, $name, &$oldFile) {
        $i = user_index($d, $uid);
        $k = $isEmp ? 'employer' : 'profile'; $f = $isEmp ? 'logo' : 'picture';
        $oldFile = $d['users'][$i][$k][$f] ?? null;
        $d['users'][$i][$k][$f] = $name; $d['users'][$i][$k]['updated'] = time();
    });
    remove_upload($oldFile);
    flash_set('Profile picture updated successfully!');
} elseif ($act === 'cv' && !$isEmp && has_work($u)) {
    [$name, $err, $orig] = save_upload($_FILES['cv'] ?? null, ['pdf'], 'CV', MAX_PDF);
    if ($err || !$name) { flash_set('!' . ($err ?: 'Upload your CV.')); header('Location: ' . $back); exit; }
    $size = (int)($_FILES['cv']['size'] ?? 0); $oldFile = null;
    db_update(function (&$d) use ($uid, $name, $orig, $size, &$oldFile) {
        $i = user_index($d, $uid);
        $oldFile = $d['users'][$i]['profile']['cv'] ?? null;
        $d['users'][$i]['profile']['cv'] = $name; $d['users'][$i]['profile']['cv_name'] = $orig; $d['users'][$i]['profile']['cv_size'] = $size;
    });
    remove_upload($oldFile);
    flash_set('CV updated successfully!');
}
header('Location: ' . $back);
