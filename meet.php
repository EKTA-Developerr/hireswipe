<?php
require 'config.php';
require_login();
$u = current_user();
if (!user_role($u)) { header('Location: dashboard.php'); exit; }
subscription_gate($u);
$role = user_role($u);
$isEmp = $role === 'hire';

$mid = strtolower(trim((string)($_GET['id'] ?? '')));
$mid = preg_match('/^([a-z0-9]{3})-?([a-z0-9]{4})-?([a-z0-9]{3})$/', $mid, $m) ? "$m[1]-$m[2]-$m[3]" : '';
$d = db_load();
$iv = $mid ? find_interview_by_mid($d, $mid) : null;
$mine = $iv && ((string)$iv['employer_id'] === (string)$u['id'] || (string)$iv['seeker_id'] === (string)$u['id']);

app_head('Join interview');
$back = '<a href="interview.php" class="back">‹ Interviews</a>';
echo $back;

if (!$iv || !$mine):
?>
  <div class="empty" style="margin-top:20px">
    <div class="empty-ic">🔎</div>
    <h3>Meeting not found</h3>
    <p>Check the meeting ID. You can only join interviews you were invited to.</p>
  </div>
  <form method="get" class="joinbox"><div class="mapbar"><input type="text" name="id" placeholder="e.g. k7m-4xqd-p9r" value="<?= e($_GET['id'] ?? '') ?>" required maxlength="14"><button class="btn sm">Join</button></div></form>
<?php else:
    $st = iv_status($iv);
    $other = find_user($d, 'id', $isEmp ? $iv['seeker_id'] : $iv['employer_id']);
    $who = $isEmp ? ($other['name'] ?? 'Candidate') : ($iv['company'] ?: ($other['name'] ?? 'Employer'));
    $auto = !empty($iv['auto']) && empty($iv['unscheduled']);
    $awaiting = !empty($iv['unscheduled']);
    $link = meeting_link($iv['meeting_id']);
?>
  <div class="meetcard">
    <div class="meet-ic">🎥</div>
    <h1><?= e($iv['title']) ?></h1>
    <div class="muted">with <b><?= e($who) ?></b></div>
    <div class="ivstat"><?= chip_html($st, $iv) ?></div>
    <div class="panel" style="margin-top:14px">
      <?php if ($awaiting): ?>
        <div class="kv"><span>Date and time</span><b>Not scheduled yet</b></div>
      <?php elseif ($auto): ?>
        <div class="kv"><span>Created</span><b><?= e(date('d M Y, g:i A', $iv['created_at'])) ?></b></div>
        <div class="kv"><span>Joining</span><b>Any time</b></div>
      <?php else: ?>
        <div class="kv"><span>Date</span><b><?= e(iv_date_text($iv)) ?>, <?= e(date('d M Y', $iv['start'])) ?></b></div>
        <div class="kv"><span>Time</span><b><?= e(iv_time_text($iv)) ?></b></div>
        <div class="kv"><span>Duration</span><b><?= (int)$iv['duration'] ?> minutes</b></div>
      <?php endif; ?>
      <?php if (!$awaiting): ?><div class="kv"><span>Meeting ID</span><b><?= e($iv['meeting_id']) ?></b></div><?php endif; ?>
      <?php if (!empty($iv['notes'])): ?><div class="kv"><span>Notes</span><b><?= e($iv['notes']) ?></b></div><?php endif; ?>
    </div>

    <?php if (iv_can_join($iv)): ?>
      <a class="btn livebtn" href="<?= e($link) ?>" target="_blank" rel="noopener">🎥 Join video call</a>
      <p class="hint center">Opens in a new tab. Allow camera and microphone when your browser asks.</p>
    <?php elseif ($awaiting): ?>
      <button class="btn" disabled style="opacity:.55">Waiting for the interview to be scheduled</button>
      <?php if ($isEmp): ?><a class="btn sm" style="margin-top:10px" href="interview_new.php?iid=<?= e($iv['id']) ?>">📅 Schedule now</a>
      <?php else: ?><p class="hint center">The company will choose a date and time. You will get a notification with the link.</p><?php endif; ?>
    <?php elseif ($st === 'cancelled'): ?>
      <div class="error" style="margin-top:14px">This interview was cancelled.</div>
    <?php elseif ($st === 'ended'): ?>
      <div class="hint center" style="margin-top:14px">This interview has ended.</div>
    <?php else: ?>
      <button class="btn" disabled style="opacity:.55">Join opens 15 minutes before the start</button>
      <p class="hint center">Starts <?= e(date('g:i A', $iv['start'])) ?>. This page will let you in then.</p>
    <?php endif; ?>

    <?php if (!$awaiting): ?>
    <div class="copyrow">
      <button type="button" class="btn sm ghost" data-copy="<?= e($iv['meeting_id']) ?>">Copy meeting ID</button>
      <button type="button" class="btn sm ghost" data-copy="<?= e($link) ?>">Copy link</button>
    </div>
    <?php endif; ?>
  </div>
<?php endif;
function chip_html($st, $iv) {
    $t = ['awaiting' => ['soon', 'Awaiting schedule'], 'open' => ['live', '● Ready to join'], 'live' => ['live', '● LIVE NOW'], 'soon' => ['soon', 'Starting soon'], 'upcoming' => ['up', 'Upcoming'], 'ended' => ['end', 'Ended'], 'cancelled' => ['canc', 'Cancelled']][$st];
    return '<span class="ivchip ' . $t[0] . '">' . e($t[1]) . '</span>';
}
app_foot('interview', 0, $isEmp ? 'hire' : 'work');
