<?php
require 'config.php';
require_login();
setcookie('has_account', '1', time() + 86400 * 365, '/');
$u = current_user();

/* Only a NEW user (nothing chosen yet) sees the "choose one option" screen.
   After choosing, the option is locked and the user goes straight to their own home. */
$role = user_role($u);
if ($role) {
    header('Location: ' . (($role === 'work' && !profile_done($u)) ? 'setup.php' : home_for($role)));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $choice = $_POST['choice'] ?? '';
    if ($choice === 'work' || $choice === 'employee') {
        $new = $choice === 'work' ? 'work' : 'hire';
        $uid = $_SESSION['user_id'];
        db_update(function (&$d) use ($uid, $new) {            // lock the choice right away
            $i = user_index($d, $uid);
            if ($i !== null && empty($d['users'][$i]['role'])) $d['users'][$i]['role'] = $new;
        });
        header('Location: ' . ($new === 'work' ? 'setup.php' : 'hire.php'));
        exit;
    }
}

header_html('Welcome, ' . $u['name']);
?>
<p class="choose">Choose <b>one</b> option to continue</p>

<form method="post" id="modeForm">
  <?= csrf_field() ?>

  <label class="opt">
    <input type="radio" name="choice" value="work">
    <span class="box">
      <span class="opt-ic">🔍</span>
      <span class="opt-tx"><b>I'm looking for work</b><small>Create your profile so employers can find you</small></span>
      <span class="radio"></span>
    </span>
  </label>

  <label class="opt">
    <input type="radio" name="choice" value="employee">
    <span class="box">
      <span class="opt-ic">🧑‍💼</span>
      <span class="opt-tx"><b>I'm looking for an employee</b><small>Post a job opening and find the right person</small></span>
      <span class="radio"></span>
    </span>
  </label>

  <button type="submit" id="goBtn" disabled>Continue</button>
</form>

<hr>
<p class="whoami"><b><?= e($u['email']) ?></b> · <?= e($u['phone']) ?></p>
<a href="logout.php"><button type="button" class="btn-red">Logout</button></a>

<script>
const go = document.getElementById('goBtn');
document.querySelectorAll('#modeForm input[name=choice]').forEach(r =>
  r.addEventListener('change', () => { go.disabled = false; }));
</script>
<?php footer_html();
