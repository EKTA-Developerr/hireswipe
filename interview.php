<?php
require 'config.php';
require_login();
$u = current_user();
$role = user_role($u);
if (!$role) { header('Location: dashboard.php'); exit; }
if ($role === 'work' && !has_work($u)) { header('Location: setup.php'); exit; }
if ($role === 'hire' && !has_hire($u)) { header('Location: employer_setup.php'); exit; }
subscription_gate($u);
$uid = $u['id'];
$isEmp = $role === 'hire';

/* ---------- employer cancels an interview ---------- */
if ($isEmp && $_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'cancel') {
    $iid = (string)($_POST['iid'] ?? '');
    db_update(function (&$d) use ($uid, $iid) {
        foreach ($d['interviews'] as &$iv)
            if ($iv['id'] === $iid && (string)$iv['employer_id'] === (string)$uid) $iv['status'] = 'cancelled';
    });
    header('Location: interview.php?day=' . urlencode($_POST['day'] ?? 'live') . '&cancelled=1');
    exit;
}

$day = $_GET['day'] ?? 'live';
if (!in_array($day, ['yesterday', 'live', 'tomorrow', 'all'], true)) $day = 'live';
$d = db_load();
$all = interviews_for($d, $uid);

$count = ['yesterday' => 0, 'live' => 0, 'tomorrow' => 0, 'all' => count($all)];
foreach ($all as $iv) { $k = iv_day_key($iv); if (isset($count[$k])) $count[$k]++; }
$list = array_values(array_filter($all, fn($iv) => $day === 'all' || iv_day_key($iv) === $day));
$rank = ['awaiting' => 0, 'open' => 0, 'live' => 0, 'soon' => 1, 'upcoming' => 2, 'ended' => 3, 'cancelled' => 4];
if ($day === 'live') usort($list, fn($a, $b) => [$rank[iv_status($a)], $a['start']] <=> [$rank[iv_status($b)], $b['start']]);

function in_text($ts) {
    $s = $ts - time();
    if ($s < 3600) return 'in ' . max(1, (int)ceil($s / 60)) . ' min';
    if ($s < 86400) return 'in ' . floor($s / 3600) . ' hr ' . floor(($s % 3600) / 60) . ' min';
    return 'on ' . date('d M, g:i A', $ts);
}
function chip($iv) {
    $st = iv_status($iv);
    $map = ['awaiting' => ['soon', '⏳ Awaiting schedule'], 'open' => ['live', '● Ready to join'], 'live' => ['live', '● LIVE NOW'], 'soon' => ['soon', 'Starts ' . in_text($iv['start'])], 'upcoming' => ['up', 'Starts ' . in_text($iv['start'])],
            'ended' => ['end', 'Ended'], 'cancelled' => ['canc', 'Cancelled']];
    return '<span class="ivchip ' . $map[$st][0] . '">' . e($map[$st][1]) . '</span>';
}

app_head('Interviews');
?>
<div class="ivhead">
  <h1 class="page-title" style="margin:0 !important">Schedule</h1>
  <?php if ($isEmp): ?><a class="btn sm" href="interview_new.php">＋ Schedule</a><?php endif; ?>
</div>

<?php if (isset($_GET['created'])): $ci = find_interview_by_mid($d, $_GET['created']); if ($ci): ?>
  <div class="success">
    ✓ Interview scheduled. Meeting ID <b><?= e($ci['meeting_id']) ?></b>
    <button type="button" class="copy" data-copy="<?= e($ci['meeting_id']) ?>">Copy ID</button>
    <button type="button" class="copy" data-copy="<?= e(meeting_link($ci['meeting_id'])) ?>">Copy link</button>
  </div>
<?php endif; endif; ?>
<?php if (isset($_GET['cancelled'])): ?><div class="success">Interview cancelled. The candidate will see it in notifications.</div><?php endif; ?>

<form class="joinbox" method="get" action="meet.php">
  <label class="lbl" style="margin:0 0 6px">Join with meeting ID</label>
  <div class="mapbar">
    <input type="text" name="id" placeholder="e.g. k7m-4xqd-p9r" required maxlength="14" autocomplete="off" autocapitalize="off">
    <button class="btn sm">Join</button>
  </div>
</form>

<div class="tabs">
  <a href="interview.php?day=yesterday" class="<?= $day === 'yesterday' ? 'on' : '' ?>">Yesterday<?php if ($count['yesterday']): ?><b><?= $count['yesterday'] ?></b><?php endif; ?></a>
  <a href="interview.php?day=live"      class="<?= $day === 'live' ? 'on' : '' ?>">Live<?php if ($count['live']): ?><b><?= $count['live'] ?></b><?php endif; ?></a>
  <a href="interview.php?day=tomorrow"  class="<?= $day === 'tomorrow' ? 'on' : '' ?>">Tomorrow<?php if ($count['tomorrow']): ?><b><?= $count['tomorrow'] ?></b><?php endif; ?></a>
  <a href="interview.php?day=all"       class="<?= $day === 'all' ? 'on' : '' ?>">All</a>
</div>
<div class="muted sm" style="margin:-6px 2px 12px">
  <?= ['yesterday' => date('l, d M', strtotime('-1 day')), 'live' => 'Today · ' . date('l, d M'), 'tomorrow' => date('l, d M', strtotime('+1 day')), 'all' => 'Every scheduled interview'][$day] ?>
</div>

<?php if (!$list): ?>
  <div class="empty">
    <div class="empty-ic"><?= $day === 'live' ? '🎥' : '📅' ?></div>
    <h3>No data found</h3>
    <p><?= $isEmp ? 'When you and a job seeker are both interested, the interview shows here and you choose its date and time. You can also schedule one yourself.' : 'When you and an employer are both interested, your interview shows here. The video link appears once the company schedules it.' ?></p>
    <?php if ($isEmp): ?><a class="btn" href="interview_new.php">＋ Schedule interview</a><?php endif; ?>
  </div>
<?php endif; ?>

<?php foreach ($list as $iv):
    $st = iv_status($iv);
    $other = find_user($d, 'id', $isEmp ? $iv['seeker_id'] : $iv['employer_id']);
    $who = $isEmp ? ($other['name'] ?? 'Candidate') : ($iv['company'] ?: ($other['name'] ?? 'Employer'));
    $src = $other ? ($isEmp ? pic_src($other) : logo_src($other)) : ''; ?>
  <div class="ivcard <?= $st ?>">
    <div class="ivtop">
      <?php if ($src): ?><img class="mini" src="<?= e($src) ?>" alt="">
      <?php else: ?><div class="mini ph" style="background:<?= e(avatar_color($who)) ?>;color:#fff"><?= e(initials_of($who)) ?></div><?php endif; ?>
      <div class="ivwho">
        <b><?= e($who) ?></b>
        <div class="muted sm"><?= e($iv['title']) ?><?= $isEmp ? '' : ' · ' . e($other['name'] ?? '') ?></div>
      </div>
      <?= chip($iv) ?>
    </div>
    <?php if (!empty($iv['unscheduled'])): ?>
      <div class="ivwhen">🗓 <?= $isEmp ? 'Both of you are interested. <b>Choose a date and time</b> to schedule this interview.' : 'Waiting for <b>' . e($iv['company'] ?: 'the company') . '</b> to set the date and time.' ?></div>
    <?php elseif (!empty($iv['auto'])): ?>
      <div class="ivwhen">🗓 Created <b><?= e(lcfirst(time_ago($iv['created_at']))) ?></b> <span class="muted">· join any time</span></div>
    <?php else: ?>
      <div class="ivwhen">🗓 <b><?= e(iv_date_text($iv)) ?></b> · <?= e(iv_time_text($iv)) ?> <span class="muted">(<?= (int)$iv['duration'] ?> min)</span></div>
    <?php endif; ?>
    <?php if (empty($iv['unscheduled'])): ?>
    <div class="ivmeet">
      <div><small>Meeting ID</small><b><?= e($iv['meeting_id']) ?></b></div>
      <button type="button" class="copy" data-copy="<?= e($iv['meeting_id']) ?>">Copy ID</button>
    </div>
    <div class="ivmeet">
      <div class="ivlink"><small>Meeting link</small><a href="<?= e(meeting_link($iv['meeting_id'])) ?>" target="_blank" rel="noopener"><?= e(meeting_link($iv['meeting_id'])) ?></a></div>
      <button type="button" class="copy" data-copy="<?= e(meeting_link($iv['meeting_id'])) ?>">Copy</button>
    </div>
    <?php endif; ?>
    <?php if (!empty($iv['notes'])): ?><div class="muted sm" style="margin-top:8px">📝 <?= e($iv['notes']) ?></div><?php endif; ?>
    <div class="ivbtns">
      <?php if ($st === 'cancelled'): ?>
        <span class="muted sm">This interview was cancelled.</span>
      <?php elseif ($st === 'awaiting'): ?>
        <?php if ($isEmp): ?><a class="btn sm" href="interview_new.php?iid=<?= e($iv['id']) ?>">📅 Schedule now</a>
        <?php else: ?><span class="muted sm">You will get a notification and the video link once it is scheduled.</span><?php endif; ?>
      <?php elseif (iv_can_join($iv)): ?>
        <a class="btn sm <?= in_array($st, ['live', 'open']) ? 'livebtn' : '' ?>" href="meet.php?id=<?= e($iv['meeting_id']) ?>">🎥 Join now</a>
      <?php elseif ($st === 'ended'): ?>
        <a class="btn sm ghost" href="meet.php?id=<?= e($iv['meeting_id']) ?>">Details</a>
      <?php else: ?>
        <a class="btn sm ghost" href="meet.php?id=<?= e($iv['meeting_id']) ?>">Details</a>
        <span class="muted sm">Join opens 15 min before the start</span>
      <?php endif; ?>
      <?php if ($isEmp && in_array($st, ['awaiting', 'upcoming', 'soon', 'live', 'open'], true)): ?>
        <form method="post" onsubmit="return confirm('Cancel this interview?')"><?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel"><input type="hidden" name="iid" value="<?= e($iv['id']) ?>"><input type="hidden" name="day" value="<?= e($day) ?>">
          <button class="btn sm ghost danger">Cancel</button></form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php app_foot('interview', $isEmp ? 0 : pending_invites($d, $uid), $isEmp ? 'hire' : 'work');
