<?php
require __DIR__ . '/config.php';
$token = $_GET['token'] ?? '';
$d = db_load();
$row = null;
foreach ($d['resets'] as $mail => $r) {
    if (hash_equals($r['token_hash'], hash('sha256', $token)) && $r['expires_at'] > time()) { $row = ['email' => $mail]; break; }
}
$errors = [];

if ($row && $_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $errors['password'] = 'Your session expired. Please try again.';
} elseif ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';
    if ($m = v_pass($pass)) {
        $errors['password'] = $m;
    } else {
        foreach ($d['users'] as &$u) {
            if ($u['email'] === $row['email']) $u['password'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        unset($u);
        unset($d['resets'][$row['email']]);
        db_save($d);
        header('Location: login.php?reset=1');
        exit;
    }
}
header_html('Reset Password');
if (!$row) {
    echo '<div class="error">Invalid or expired link.</div><a href="forgot.php">Request a new one</a>';
} else {
?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="password" name="password" placeholder="New password"<?= cls($errors,'password') ?> required>
  <?= err($errors,'password') ?>
  <button type="submit">Update Password</button>
</form>
<?php }
footer_html();
