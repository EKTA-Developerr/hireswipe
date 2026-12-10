<?php
require 'config.php';
require_login();
setcookie('has_account', '1', time() + 86400 * 365, '/');
$u = current_user();

/* A4: after sign in the system decides where to send the user.
   only a job seeker profile -> job seeker Home | only an employer profile -> employer Home | both -> employer Home | none -> choose a role */
$landing = landing_role($u);
if ($landing && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (($u['role'] ?? null) !== $landing) {
        $uid = $u['id'];
        db_update(function (&$d) use ($uid, $landing) { $i = user_index($d, $uid); if ($i !== null) $d['users'][$i]['role'] = $landing; });
    }
    header('Location: ' . home_for($landing));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $choice = $_POST['choice'] ?? '';
    if ($choice === 'work' || $choice === 'employee') {
        $new = $choice === 'work' ? 'work' : 'hire';
        $uid = $_SESSION['user_id'];
        db_update(function (&$d) use ($uid, $new) { $i = user_index($d, $uid); if ($i !== null) $d['users'][$i]['role'] = $new; });
        header('Location: ' . ($new === 'work' ? 'setup.php' : 'employer_setup.php'));
        exit;
    }
}

header_html('Welcome, ' . $u['name']);
?>
<p class="choose">Choose <b>one</b> option to continue</p>

<form method="post" id="modeForm">
  <?= csrf_field() ?>

  <label class="opt">
    <input type="radio" name="choice" value="employee">
    <span class="box">
      <span class="opt-ic">🧑‍💼</span>
      <span class="opt-tx"><b>Looking for an Employee</b><small>Post a job opening and find the right person</small></span>
      <span class="radio"></span>
    </span>
  </label>

  <label class="opt">
    <input type="radio" name="choice" value="work">
    <span class="box">
      <span class="opt-ic">🔍</span>
      <span class="opt-tx"><b>Looking for Work</b><small>Create your profile so employers can find you</small></span>
      <span class="radio"></span>
    </span>
  </label>

  <button type="submit" id="goBtn" disabled>Continue</button>
</form>

<hr>
<p class="whoami"><b><?= e($u['email']) ?></b> · <?= e($u['phone'] ?? '') ?></p>
<a href="logout.php"><button type="button" class="btn-red">Logout</button></a>

<script>
const go = document.getElementById('goBtn');
document.querySelectorAll('#modeForm input[name=choice]').forEach(r =>
  r.addEventListener('change', () => { go.disabled = false; }));
</script>
<?php footer_html();
