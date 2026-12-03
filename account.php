<?php
require 'config.php';
require_login();
require_role('hire');
$uid = $_SESSION['user_id'];
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'save') {
        $name = trim($_POST['name'] ?? '');
        $company = trim($_POST['company'] ?? '');
        $len = fn($s) => preg_match_all('/./us', $s);
        if ($len($name) < 2 || $len($name) > 80)        $err = 'Enter your name (2 to 80 characters).';
        elseif ($len($company) > 80)                    $err = 'Company name can be up to 80 characters.';
        else {
            db_update(function (&$d) use ($uid, $name, $company) {
                $i = user_index($d, $uid);
                if ($i !== null) { $d['users'][$i]['name'] = $name; $d['users'][$i]['company'] = $company; }
            });
            header('Location: account.php?saved=1');
            exit;
        }
    }
    if ($act === 'reset') {
        db_update(function (&$d) use ($uid) {
            $i = user_index($d, $uid);
            if ($i === null) return;
            foreach (array_keys($d['users'][$i]['cand_swipes'] ?? []) as $sid) {   // also clears the candidates' "shortlisted you" notices
                $j = user_index($d, $sid);
                if ($j !== null) $d['users'][$j]['notifs'] = array_values(array_filter($d['users'][$j]['notifs'] ?? [], fn($n) => (string)$n['from'] !== (string)$d['users'][$i]['id']));
            }
            $d['users'][$i]['cand_swipes'] = [];
        });
        header('Location: account.php?done=1');
        exit;
    }
}

$u = current_user();
$d = db_load();
$dec = $u['cand_swipes'] ?? [];
$sel = count(array_filter($dec, fn($s) => ($s['d'] ?? '') === 'right'));
$rej = count($dec) - $sel;
$jobs = employer_jobs($d, $uid);
$ivs = array_filter(interviews_for($d, $uid), fn($iv) => (string)$iv['employer_id'] === (string)$uid && ($iv['status'] ?? '') !== 'cancelled');

app_head('Profile');
?>
<div class="prof-top">
  <div class="avatar big ph"><?= e(initials_of($u['name'])) ?></div>
  <h1><?= e($u['name']) ?></h1>
  <div class="muted"><?= e(($u['company'] ?? '') !== '' ? $u['company'] . ' · ' : '') ?>Employer</div>
</div>
<?php if (isset($_GET['saved'])): ?><div class="success">Profile saved.</div><?php endif; ?>
<?php if (isset($_GET['done'])): ?><div class="success">All your swipes were cleared. Every candidate is back in the deck.</div><?php endif; ?>
<?php if ($err): ?><div class="error"><?= e($err) ?></div><?php endif; ?>

<div class="stats3">
  <div><b><?= count($jobs) ?></b><span>Jobs posted</span></div>
  <div><b><?= $sel ?></b><span>Shortlisted</span></div>
  <div><b><?= count($ivs) ?></b><span>Interviews</span></div>
</div>

<form method="post" class="jobform formcard">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <label class="lbl">Your name</label>
  <input type="text" name="name" value="<?= e($u['name']) ?>" required minlength="2" maxlength="80">
  <label class="lbl">Company name</label>
  <input type="text" name="company" value="<?= e($u['company'] ?? '') ?>" placeholder="Used when you post jobs" maxlength="80">
  <button class="btn">Save profile</button>
</form>

<div class="panel" style="margin-top:16px">
  <div class="kv"><span>Email</span><b><?= e($u['email']) ?></b></div>
  <div class="kv"><span>Phone</span><b><?= e($u['phone']) ?></b></div>
  <div class="kv"><span>Candidates rejected</span><b><?= $rej ?></b></div>
</div>
<a class="btn ghost" href="shortlist.php">⭐ Shortlisted candidates (<?= $sel ?>)</a>
<form method="post" onsubmit="return confirm('Clear all your swipes and start over?')">
  <?= csrf_field() ?><input type="hidden" name="action" value="reset">
  <button class="btn ghost">Reset all swipes</button>
</form>
<p class="center"><a href="logout.php">Log out</a></p>
<?php app_foot('account', 0, 'hire');
