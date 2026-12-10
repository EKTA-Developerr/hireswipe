<?php
require __DIR__ . '/config.php';
$error = $info = ''; $errors = [];
$step = isset($_SESSION['otp_phone']) ? 2 : 1;

if (isset($_GET['change'])) { unset($_SESSION['otp_phone']); header('Location: otp_login.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $error = 'Your session expired. Please try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'send') {
        $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        if ($m = v_phone($phone)) {
            $errors['phone'] = $m;
        } else {
            $d = db_load();
            if (!find_user($d, 'phone', $phone)) {
                $error = 'This phone number is not registered. Please sign up first.';
            } else {
                $otp = (string) random_int(100000, 999999);
                $d['otps'][$phone] = ['otp_hash' => password_hash($otp, PASSWORD_DEFAULT), 'expires_at' => time() + 300, 'attempts' => 0];
                db_save($d);
                $_SESSION['otp_phone'] = $phone;
                $step = 2;

                // TODO: send $otp by SMS here (Twilio / MSG91 / Fast2SMS API).
                // DEMO ONLY: show OTP on screen. Remove this line in production!
                $info = "DEMO OTP: $otp (valid 5 minutes)";
            }
        }
    } elseif ($action === 'verify') {
        $step = 2;
        $phone = $_SESSION['otp_phone'] ?? '';
        $code  = trim($_POST['otp'] ?? '');
        if (!preg_match('/^\d{6}$/', $code)) {
            $errors['otp'] = 'Enter a valid OTP.';
        } else {
            $d = db_load();
            $idx = $phone;
            $row = $d['otps'][$idx] ?? null;
            if (!$row || $row['expires_at'] < time() || $row['attempts'] >= 5) {
                $error = 'OTP expired or too many attempts. Request a new one.';
            } elseif (password_verify($code, $row['otp_hash'])) {
                $user = find_user($d, 'phone', $phone);
                unset($d['otps'][$idx]);
                db_save($d);
                unset($_SESSION['otp_phone']);
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                header('Location: dashboard.php');
                exit;
            } else {
                $d['otps'][$idx]['attempts']++;
                db_save($d);
                $errors['otp'] = 'Enter a valid OTP.';
            }
        }
    }
}
header_html('Phone Sign In');
if ($error) echo '<div class="error">' . e($error) . '</div>';
if ($info)  echo '<div class="success">' . e($info) . '</div>';
if ($step === 1): ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="send">
  <input type="tel" name="phone" placeholder="Registered phone number"<?= cls($errors,'phone') ?> required>
  <?= err($errors,'phone') ?>
  <button type="submit">Send OTP</button>
</form>
<?php else: ?>
<p style="font-size:14px">OTP sent to <b><?= e($_SESSION['otp_phone'] ?? '') ?></b></p>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="verify">
  <input type="text" name="otp" placeholder="Enter 6-digit OTP" maxlength="6"<?= cls($errors,'otp') ?> required>
  <?= err($errors,'otp') ?>
  <button type="submit">Verify &amp; Sign In</button>
</form>
<div class="links"><a href="otp_login.php?change=1">Change number / Resend</a></div>
<?php endif; ?>
<div class="links"><a href="login.php">Sign in with email</a><a href="signup.php">Sign up</a></div>
<?php footer_html();
