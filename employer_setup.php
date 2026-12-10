<?php
/* Employer setup wizard: Company > Location > Industry > Position > Employment type > Salary > Job detail > Logo (client doc B2-B7) */
require 'config.php';
require_login();
$me = require_role('hire', false, false);
$old = $me['employer'] ?? [];
$errors = [];
$val = $old;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
        $errors['logo'] = 'Your logo is too big (max 1 MB).';
    } elseif (!csrf_ok()) {
        $errors['company'] = 'Your session expired. Please submit again.';
    } else {
        [$errors, $emp, $newFiles] = employer_process($_POST, $_FILES, $old, $me, false);
        $val = $_POST;
        if (!$errors) {
            $uid = $me['id'];
            db_update(function (&$d) use ($uid, $emp) { employer_commit($d, $uid, $emp); });
            if (!empty($old['logo']) && $old['logo'] !== $emp['logo']) remove_upload($old['logo']);
            header('Location: hire.php');
            exit;
        }
        foreach ($newFiles as $f) remove_upload($f);
    }
}
wizard_page('Set up your company', employer_blocks($val, $errors, $old), $errors, 'Save and find candidates', flash_get());
