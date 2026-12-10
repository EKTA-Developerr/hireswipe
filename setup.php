<?php
/* Job seeker setup wizard: one question per screen (client doc C1-C9) */
require 'config.php';
require_login();
$me = require_role('work', false, false);
$old = $me['profile'] ?? [];
$errors = [];
$val = $old ? $old : ['name' => $me['name']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
        $errors['picture'] = 'Your files are too big. Picture max 1 MB, CV max 5 MB.';
    } elseif (!csrf_ok()) {
        $errors['name'] = 'Your session expired. Please submit again.';
    } else {
        [$errors, $profile, $newFiles] = seeker_process($_POST, $_FILES, $old, false);
        $val = seeker_val_from_post($_POST, $old);
        if (!$errors) {
            $uid = $me['id'];
            db_update(function (&$d) use ($uid, $profile) { seeker_commit($d, $uid, $profile); });
            seeker_cleanup($old, $profile);
            header('Location: home.php');
            exit;
        }
        foreach ($newFiles as $f) remove_upload($f);          // files saved before a validation error are not kept
    }
}
wizard_page('Set up your profile', seeker_blocks($val, $errors, $old), $errors, 'Save and find jobs', flash_get());
