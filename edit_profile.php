<?php
/* Edit Basic Details (client doc K3): every field filled in during setup, for the role in use */
require 'config.php';
require_login();
$u = current_user();
$isEmp = user_role($u) === 'hire';
if (!user_role($u)) { header('Location: dashboard.php'); exit; }
$me = require_role($isEmp ? 'hire' : 'work', false);
$old = $isEmp ? ($me['employer'] ?? []) : ($me['profile'] ?? []);
$errors = []; $val = $old;
if ($isEmp) { $val += ['contact' => $me['phone'] ?? '', 'company_email' => $me['email'] ?? '']; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
        $errors[$isEmp ? 'logo' : 'picture'] = 'Your files are too big. Picture max 1 MB, CV max 5 MB.';
    } elseif (!csrf_ok()) {
        $errors['name'] = 'Your session expired. Please submit again.';
    } else {
        $uid = $me['id'];
        if ($isEmp) {
            [$errors, $new, $files] = employer_process($_POST, $_FILES, $old, $me, true);
            $val = $_POST;
            if (!$errors) { db_update(function (&$d) use ($uid, $new) { employer_commit($d, $uid, $new); }); if (!empty($old['logo']) && $old['logo'] !== $new['logo']) remove_upload($old['logo']); }
        } else {
            [$errors, $new, $files] = seeker_process($_POST, $_FILES, $old, true);
            $val = seeker_val_from_post($_POST, $old);
            if (!$errors) { db_update(function (&$d) use ($uid, $new) { seeker_commit($d, $uid, $new); }); seeker_cleanup($old, $new); }
        }
        if (!$errors) { flash_set('Profile updated successfully!'); header('Location: ' . ($isEmp ? 'account.php' : 'profile.php')); exit; }
        foreach ($files as $f) remove_upload($f);
    }
}
$blocks = $isEmp ? employer_blocks($val, $errors, $old, true) : seeker_blocks($val, $errors, $old, true);

app_head('Edit Basic Details');
echo '<link rel="stylesheet" href="vendor/leaflet/leaflet.css">';
?>
<a href="<?= $isEmp ? 'account.php' : 'profile.php' ?>" class="back">‹ Profile</a>
<h1 class="page-title" style="margin-top:8px">Edit Basic Details</h1>
<?php if ($errors): ?><div class="error">Please fix the highlighted fields.</div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="jobform formcard grid" novalidate>
  <?= csrf_field() ?>
  <?php foreach ($blocks as $k => $b): ?>
    <div class="fld <?= in_array($k, ['location', 'tickets', 'industries', 'looking_for', 'picture', 'logo', 'cv', 'detail', 'about']) ? 'full' : '' ?>">
      <label class="lbl"><?= e(rtrim($b[0], '?')) ?></label>
      <?= $b[2] ?>
    </div>
  <?php endforeach; ?>
  <button class="btn">Update profile</button>
  <a class="btn ghost" href="<?= $isEmp ? 'account.php' : 'profile.php' ?>">Cancel</a>
</form>
<script src="vendor/leaflet/leaflet.js"></script><script src="mapfield.js"></script><script src="crop.js"></script>
<script>
document.querySelectorAll('.tkfile input').forEach(function (f) { f.addEventListener('change', function () { if (f.files[0]) f.parentNode.firstChild.textContent = '📎 ' + f.files[0].name; }); });
var cv = document.getElementById('cvfile');
if (cv) cv.addEventListener('change', function () { var f = cv.files[0]; if (f) document.getElementById('cvinfo').textContent = '📄 ' + f.name + ' · ' + (f.size >= 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB'); });
</script>
<?php app_foot($isEmp ? 'account' : 'profile', 0, $isEmp ? 'hire' : 'work');
