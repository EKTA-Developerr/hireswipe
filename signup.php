<?php
require __DIR__ . '/config.php';
$errors = []; $exists = false;
$name = $phone = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';

    if ($m = v_name($name))   $errors['name']     = $m;
    if ($m = v_phone($phone)) $errors['phone']    = $m;
    if ($m = v_email($email)) $errors['email']    = $m;
    if ($m = v_pass($pass))   $errors['password'] = $m;

    if (!$errors) {
        $d = db_load();
        if (find_user($d, 'email', $email)) { $errors['email'] = 'This email is already registered.'; $exists = true; }
        if (find_user($d, 'phone', $phone)) { $errors['phone'] = 'This phone number is already registered.'; $exists = true; }
        if (!$errors) {
            $d['users'][] = [
                'id' => count($d['users']) + 1 + time(), 'name' => $name, 'phone' => $phone, 'email' => $email,
                'password' => password_hash($pass, PASSWORD_DEFAULT), 'created_at' => date('c'),
                'role' => null,           // new user: shown the "choose one option" screen once
            ];
            db_save($d);
            header('Location: login.php?registered=1');
            exit;
        }
    }
}
header_html('Sign Up');
if ($errors) echo '<div class="error">Please fix the errors below.</div>';
if ($exists) echo '<p><a href="login.php"><button type="button">Sign In instead</button></a></p>';
?>
<form method="post" novalidate>
  <input type="text" name="name" placeholder="Full name" value="<?= e($name) ?>"<?= cls($errors,'name') ?> required>
  <?= err($errors,'name') ?>
  <input type="tel" name="phone" placeholder="Phone number" value="<?= e($phone) ?>"<?= cls($errors,'phone') ?> required>
  <?= err($errors,'phone') ?>
  <input type="email" name="email" placeholder="Email ID" value="<?= e($email) ?>"<?= cls($errors,'email') ?> required>
  <?= err($errors,'email') ?>
  <input type="password" name="password" placeholder="Password (min 6)"<?= cls($errors,'password') ?> required>
  <?= err($errors,'password') ?>
  <button type="submit">Create Account</button>
</form>
<div class="links"><a href="login.php">Already have an account? Sign in</a></div>
<?php footer_html();
