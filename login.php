<?php
require __DIR__ . '/config.php';
$errors = []; $error = ''; $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $error = 'Your session expired. Please try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';
    if ($m = v_email($email)) $errors['email'] = $m;
    if ($pass === '')         $errors['password'] = 'Enter a valid password.';

    if (!$errors) {
        $u = find_user(db_load(), 'email', $email);
        if ($u && password_verify($pass, $u['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $u['id'];
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Invalid email or password.';
    }
}
header_html('Sign In');
if (isset($_GET['registered'])) echo '<div class="success">Account created! Please sign in.</div>';
if (isset($_GET['reset']))      echo '<div class="success">Password updated. Please sign in.</div>';
if ($error) echo '<div class="error">' . e($error) . '</div>';
?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="email" name="email" placeholder="Email ID" value="<?= e($email) ?>"<?= cls($errors,'email') ?> required>
  <?= err($errors,'email') ?>
  <input type="password" name="password" placeholder="Password"<?= cls($errors,'password') ?> required>
  <?= err($errors,'password') ?>
  <button type="submit">Sign In</button>
</form>
<div class="links"><a href="forgot.php">Forgot password?</a><a href="signup.php">Create account</a></div>
<hr>
<a href="otp_login.php"><button type="button" style="background:#059669">Sign in with Phone &amp; OTP</button></a>
<?php if (GOOGLE_CLIENT_ID !== ''): ?><a href="google_login.php"><button type="button" class="btn-outline" style="margin-top:10px">Continue with Google</button></a><?php endif; ?>
<?php footer_html();
