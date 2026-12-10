<?php
require __DIR__ . '/config.php';
$msg = ''; $errors = []; $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $msg = 'Your session expired. Please try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if ($m = v_email($email)) {
        $errors['email'] = $m;
    } else {
        $d = db_load();
        if (find_user($d, 'email', $email)) {
            $token = bin2hex(random_bytes(32));
            $d['resets'][$email] = ['token_hash' => hash('sha256', $token), 'expires_at' => time() + 1800];
            db_save($d);
            $link = 'http://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['REQUEST_URI']), '/') . '/reset.php?token=' . $token;

            // Production: mail($email, 'Reset password', "Click: $link");
            // DEMO ONLY: show link on screen.
            $msg = 'DEMO reset link: <a href="' . e($link) . '">Reset password</a>';
        } else {
            $msg = 'If this email exists, a reset link has been sent.';
        }
    }
}
header_html('Forgot Password');
if ($msg) echo '<div class="success">' . $msg . '</div>';
?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="email" name="email" placeholder="Your registered email" value="<?= e($email) ?>"<?= cls($errors,'email') ?> required>
  <?= err($errors,'email') ?>
  <button type="submit">Send Reset Link</button>
</form>
<div class="links"><a href="login.php">Back to sign in</a></div>
<?php footer_html();
