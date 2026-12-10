<?php
require __DIR__ . '/config.php';
$errors = []; $exists = false; $error = '';
$name = $phone = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $error = 'Your session expired. Please try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['confirm'] ?? '';

    if ($m = v_name($name))   $errors['name']     = $m;
    if ($m = v_phone($phone)) $errors['phone']    = $m;
    if ($m = v_email($email)) $errors['email']    = $m;
    if ($m = v_pass($pass))   $errors['password'] = $m;
    if ($pass2 === '' || $pass2 !== $pass) $errors['confirm'] = 'Enter a valid confirm password.';

    if (!$errors) {
        $created = db_update(function (&$d) use ($name, $phone, $email, $pass, &$errors, &$exists) {
            if (find_user($d, 'email', $email)) { $errors['email'] = 'This email is already registered.'; $exists = true; }
            if (find_user($d, 'phone', $phone)) { $errors['phone'] = 'This phone number is already registered.'; $exists = true; }
            if ($errors) return false;
            $parts = preg_split('/\s+/', $name, 2);
            $id = (int)(time() . random_int(100, 999));
            $d['users'][] = [
                'id' => $id, 'name' => $name, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'phone' => $phone, 'email' => $email,
                'password' => password_hash($pass, PASSWORD_DEFAULT), 'sign_in' => 'password', 'created_at' => date('c'),
                'role' => null,           // new user: shown the "choose one option" screen once
            ];
            ensure_trial($d, $id);        // every new user gets a 14-day free trial
            return true;
        });
        if ($created) { header('Location: login.php?registered=1'); exit; }
    }
}
header_html('Sign Up');
if ($error) echo '<div class="error">' . e($error) . '</div>';
elseif ($errors) echo '<div class="error">Please fix the errors below.</div>';
if ($exists) echo '<p><a href="login.php"><button type="button">Sign In instead</button></a></p>';
?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="text" name="name" placeholder="Full name" value="<?= e($name) ?>"<?= cls($errors,'name') ?> required>
  <?= err($errors,'name') ?>
  <input type="tel" name="phone" placeholder="Phone number" value="<?= e($phone) ?>"<?= cls($errors,'phone') ?> required>
  <?= err($errors,'phone') ?>
  <input type="email" name="email" placeholder="Email ID" value="<?= e($email) ?>"<?= cls($errors,'email') ?> required>
  <?= err($errors,'email') ?>
  <input type="password" name="password" placeholder="Password (min 6)"<?= cls($errors,'password') ?> required>
  <?= err($errors,'password') ?>
  <input type="password" name="confirm" placeholder="Confirm password"<?= cls($errors,'confirm') ?> required>
  <?= err($errors,'confirm') ?>
  <button type="submit">Create Account</button>
</form>
<?php if (GOOGLE_CLIENT_ID !== ''): ?>
<div class="wb-or"><span>or</span></div>
<a href="google_login.php"><button type="button" class="btn-outline">Continue with Google</button></a>
<?php endif; ?>
<div class="links"><a href="login.php">Already have an account? Sign in</a></div>
<?php footer_html();
