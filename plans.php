<?php
/* Update Plan (client doc L1-L3): 14-day free trial, then Monthly / Quarterly / Yearly. No real payment in Phase 1. */
require 'config.php';
require_login();
$u = current_user();
$role = user_role($u) ?: 'work';
$uid = $u['id'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && isset(PLANS()[$_POST['plan'] ?? ''])) {
    $plan = $_POST['plan'];
    db_update(function (&$d) use ($uid, $plan) {
        $days = PLANS()[$plan][1];
        $cur = current_sub($d, $uid);
        $start = ($cur && $cur['end'] > time() && $cur['plan'] !== 'trial') ? $cur['end'] : time();      // renewing extends a running paid plan
        $d['subscriptions'][] = ['id' => new_id('s'), 'user_id' => (int)$uid, 'plan' => $plan, 'start' => $start, 'end' => $start + $days * 86400];
    });
    flash_set('You are now on the ' . PLANS()[$plan][0] . ' plan.');
    header('Location: plans.php');
    exit;
}
$d = db_load();
$s = current_sub($d, $uid);
if (!$s) { db_update(fn(&$dd) => ensure_trial($dd, $uid)); $d = db_load(); $s = current_sub($d, $uid); }
$active = $s && $s['end'] > time();
$flash = flash_get();
$back = $role === 'hire' ? 'account.php' : 'profile.php';

app_head('Update Plan');
?>
<a href="<?= $back ?>" class="back">‹ Profile</a>
<h1 class="page-title" style="margin-top:8px">Update Plan</h1>
<?php if (isset($_GET['expired']) || !$active): ?><div class="error">Your free 14 days trial has expired. Please choose a paid plan to continue.</div><?php endif; ?>
<?php if ($flash): ?><div class="success"><?= e($flash) ?></div><?php endif; ?>
<?php if ($active): ?>
  <div class="panel planstat">
    <div class="kv"><span>Current plan</span><b><?= $s['plan'] === 'trial' ? 'Free trial' : e(PLANS()[$s['plan']][0]) ?></b></div>
    <div class="kv"><span>Started</span><b><?= e(date('d M Y', $s['start'])) ?></b></div>
    <div class="kv"><span>Ends</span><b><?= e(date('d M Y', $s['end'])) ?> <small class="muted">(<?= sub_days_left($s) ?> days left)</small></b></div>
  </div>
<?php endif; ?>
<div class="plans">
<?php foreach (PLANS() as $k => [$label, $days, $price, $note]): ?>
  <form method="post" class="plan<?= $k === 'yearly' ? ' best' : '' ?>"><?= csrf_field() ?><input type="hidden" name="plan" value="<?= e($k) ?>">
    <?php if ($k === 'yearly'): ?><span class="ribbon">Best value</span><?php endif; ?>
    <h3><?= e($label) ?></h3>
    <div class="price"><?= e(money($price)) ?><small> / <?= $days ?> days</small></div>
    <p><?= e($note) ?></p>
    <button class="btn">Get Started</button>
  </form>
<?php endforeach; ?>
</div>
<p class="hint center">Prices are placeholders until they are confirmed. No payment is taken in this version.</p>
<?php if (isset($_GET['expired']) || !$active): ?><p class="center"><a href="logout.php">Sign out</a></p><?php endif; ?>
<?php app_foot($active ? ($role === 'hire' ? 'account' : 'profile') : '', 0, $role === 'hire' ? 'hire' : 'work');
