<?php
require 'config.php';
require_login();
$u = require_role('hire', false);
$e = $u['employer'];
$uid = $u['id'];
$d = db_load();
$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'reset') {
    db_update(function (&$dd) use ($uid) { $i = user_index($dd, $uid); $dd['users'][$i]['cand_swipes'] = []; });
    flash_set('All your swipes were cleared. Every candidate is back in the deck.');
    header('Location: account.php');
    exit;
}
$dec = $u['cand_swipes'] ?? [];
$sel = count(array_filter($dec, fn($s) => ($s['d'] ?? '') === 'right'));
$rej = count($dec) - $sel;
$jobs = employer_jobs($d, $uid);
$ivs = array_filter(interviews_for($d, $uid), fn($iv) => (string)$iv['employer_id'] === (string)$uid && ($iv['status'] ?? '') !== 'cancelled');

app_head('Profile');
profile_header($u, $flash);
?>
<div class="stats3">
  <div><b><?= count($jobs) ?></b><span>Jobs posted</span></div>
  <div><b><?= $sel ?></b><span>Interested</span></div>
  <div><b><?= count($ivs) ?></b><span>Interviews</span></div>
</div>
<div class="panel" style="margin-top:16px">
  <div class="kv"><span>Position</span><b><?= e($e['position']) ?></b></div>
  <div class="kv"><span>Industry</span><b><?= e($e['industry']) ?></b></div>
  <div class="kv"><span>Location</span><b><?= e($e['location']) ?></b></div>
  <div class="kv"><span>Employment type</span><b><?= e($e['emp_type']) ?></b></div>
  <div class="kv"><span>Hiring for</span><b><?= e($e['detail']) ?></b></div>
  <div class="kv"><span>Contact</span><b><?= e($e['contact'] ?? $u['phone']) ?></b></div>
  <div class="kv"><span>Company email</span><b><?= e($e['company_email'] ?? $u['email']) ?></b></div>
  <div class="kv"><span>Candidates rejected</span><b><?= $rej ?></b></div>
</div>
<a class="btn ghost" href="shortlist.php">⭐ Shortlisted candidates (<?= $sel ?>)</a>
<?php profile_menu(); ?>
<form method="post" onsubmit="return confirm('Clear all your swipes and start over?')">
  <?= csrf_field() ?><input type="hidden" name="action" value="reset">
  <button class="btn ghost">Reset all swipes</button>
</form>
<?php app_foot('account', 0, 'hire');
