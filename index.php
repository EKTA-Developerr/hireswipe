<?php
require 'config.php';

if (!empty($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }
if (empty($_COOKIE['has_account'])) { header('Location: signup.php'); exit; }

header_html('Welcome Back');
?>
<div class="wb-note">
  <div class="wb-ic">👋</div>
  <p>Good to see you again!<br><span>You already have an account. Sign in to continue.</span></p>
</div>
<a href="login.php"><button type="button">Sign In</button></a>
<div class="wb-or"><span>or</span></div>
<a href="signup.php"><button type="button" class="btn-outline">Create a new account</button></a>
<?php footer_html();
