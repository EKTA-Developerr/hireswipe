<?php
require 'config.php';
require_login();
$u = require_role('hire');
$uid = $u['id'];
$d = db_load();

/* who can be invited: shortlisted candidates + people who applied to my jobs */
$cands = [];                                                    // id => [user, label]
foreach ($u['cand_swipes'] ?? [] as $sid => $s) {
    if (($s['d'] ?? '') !== 'right') continue;
    $x = find_user($d, 'id', $sid);
    if ($x) $cands[(int)$x['id']] = [$x, 'Shortlisted'];
}
$myjobs = employer_jobs($d, $uid);
foreach ($myjobs as $j)
    foreach (job_applicants($d, $j['id']) as [$x, $at]) if (!isset($cands[(int)$x['id']])) $cands[(int)$x['id']] = [$x, 'Applied'];

/* scheduling an interview that was created by a match / accepted invitation (it waits for the employer to choose a time) */
$iid = (string)($_GET['iid'] ?? $_POST['iid'] ?? '');
$pend = null;
foreach ($d['interviews'] ?? [] as $iv)
    if ($iid !== '' && $iv['id'] === $iid && (string)$iv['employer_id'] === (string)$uid && !empty($iv['unscheduled']) && ($iv['status'] ?? '') !== 'cancelled') $pend = $iv;
if ($pend) { $sx = find_user($d, 'id', $pend['seeker_id']); if ($sx) $cands[(int)$sx['id']] = [$sx, 'Matched']; else $pend = null; }

$f = ['cand' => $_GET['cand'] ?? '', 'job' => $_GET['job'] ?? '', 'date' => date('Y-m-d'),
      'time' => date('H:i', (int)ceil((time() + 600) / 1800) * 1800), 'duration' => '30', 'notes' => ''];
if ($pend) { $_GET['cand'] = (string)$pend['seeker_id']; $f['cand'] = (string)$pend['seeker_id']; $f['job'] = (string)($pend['job_id'] ?? ''); }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    foreach ($f as $k => $_) $f[$k] = trim((string)($_POST[$k] ?? ''));
    if ($pend) { $f['cand'] = (string)$pend['seeker_id']; $f['job'] = (string)($pend['job_id'] ?? ''); }
    $cid = ctype_digit($f['cand']) ? (int)$f['cand'] : 0;
    if (!$cid || !isset($cands[$cid])) $errors['cand'] = 'Choose a candidate.';

    $job = null;
    if ($f['job'] !== '') {
        foreach ($myjobs as $j) if ($j['id'] === $f['job']) $job = $j;
        if (!$job) $errors['job'] = 'Choose one of your jobs.';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i', $f['date'] . ' ' . $f['time']);
    $okDt = $dt && $dt->format('Y-m-d') === $f['date'] && $dt->format('H:i') === $f['time'];
    $start = $okDt ? $dt->getTimestamp() : 0;
    if (!$okDt)                          $errors['date'] = 'Pick a valid date and time.';
    elseif ($start < time() - 300)       $errors['date'] = 'That time has already passed. Pick a time from now on.';
    elseif ($start > time() + 90 * 86400) $errors['date'] = 'Pick a date within the next 90 days.';
    if (!in_array($f['duration'], ['15', '30', '45', '60', '90'], true)) $errors['duration'] = 'Choose how long it will take.';
    if (preg_match_all('/./us', $f['notes']) > 200) $errors['notes'] = 'Notes can be up to 200 characters.';

    if (!$errors) {
        $mid = '';
        $company = $job['company'] ?? ($u['company'] ?? $u['name']);
        $title = $job['title'] ?? 'Interview';
        $pendId = $pend['id'] ?? null;
        db_update(function (&$dd) use ($uid, $cid, $job, $start, $f, $company, $title, &$mid, $pendId) {
            $slot = null;
            if ($pendId) foreach ($dd['interviews'] as $k => $iv) if ($iv['id'] === $pendId && !empty($iv['unscheduled'])) $slot = $k;
            if ($slot !== null) {                                   // schedule the interview that is waiting
                $mid = $dd['interviews'][$slot]['meeting_id'];
                $dd['interviews'][$slot] = ['start' => $start, 'duration' => (int)$f['duration'], 'notes' => $f['notes'], 'status' => 'scheduled', 'scheduled_at' => time()]
                    + array_diff_key($dd['interviews'][$slot], ['unscheduled' => 1, 'auto' => 1]);
                $company = $dd['interviews'][$slot]['company'] ?: $company; $title = $dd['interviews'][$slot]['title'] ?: $title;
            } else {
                do { $mid = new_meeting_id(); } while (find_interview_by_mid($dd, $mid));
                $dd['interviews'][] = ['id' => 'i' . bin2hex(random_bytes(4)), 'meeting_id' => $mid, 'employer_id' => $uid, 'seeker_id' => $cid,
                    'job_id' => $job['id'] ?? null, 'title' => $title, 'company' => $company, 'start' => $start, 'duration' => (int)$f['duration'],
                    'notes' => $f['notes'], 'status' => 'scheduled', 'created_at' => time()];
            }
            notify($dd, $cid, 'work', 'meeting', 'Interview scheduled with ' . $company,
                $title . ' · ' . date('d M Y, g:i A', $start) . ' · Open the Interview tab to join with the video link.');
        });
        $key = ['live' => 'live', 'yesterday' => 'yesterday', 'tomorrow' => 'tomorrow'][iv_day_key(['start' => $start])] ?? 'all';
        header('Location: interview.php?day=' . $key . '&created=' . urlencode($mid));
        exit;
    }
}

function ferr($errors, $k) { return isset($errors[$k]) ? '<div class="ferr">' . e($errors[$k]) . '</div>' : ''; }
function bad($errors, $k) { return isset($errors[$k]) ? ' class="bad"' : ''; }

app_head('Schedule interview');
?>
<a href="interview.php" class="back">‹ Interviews</a>
<h1 class="page-title" style="margin-top:8px"><?= $pend ? 'Choose interview date and time' : 'Schedule an interview' ?></h1>

<?php if (!$cands): ?>
  <div class="empty">
    <div class="empty-ic">👥</div><h3>No one to invite yet</h3>
    <p>Select a candidate with ✓ on the Home page, or wait for someone to apply to your job. Then schedule the interview here.</p>
    <a class="btn" href="hire.php">Find candidates</a>
  </div>
<?php else: ?>
<?php if ($errors): ?><div class="error">Please fix the highlighted fields.</div><?php endif; ?>
<form method="post" class="jobform formcard grid">
  <?= csrf_field() ?>
  <div class="fld">
  <label class="lbl">Candidate</label>
  <?php if ($pend): ?><input type="hidden" name="iid" value="<?= e($pend['id']) ?>"><?php endif; ?>
  <select name="cand" required<?= $pend ? ' disabled' : '' ?><?= bad($errors, 'cand') ?>>
    <option value="">Choose a candidate</option>
    <?php foreach (['Matched', 'Shortlisted', 'Applied'] as $grp): ?>
      <optgroup label="<?= ['Applied' => 'Applied to your jobs', 'Matched' => 'Matched with you', 'Shortlisted' => 'Shortlisted by you'][$grp] ?>">
      <?php foreach ($cands as $id => [$x, $lab]) if ($lab === $grp): ?>
        <option value="<?= $id ?>"<?= (string)$f['cand'] === (string)$id ? ' selected' : '' ?>><?= e($x['name']) ?> · <?= e($x['profile']['location'] ?? '') ?></option>
      <?php endif; ?>
      </optgroup>
    <?php endforeach; ?>
  </select>
  <?= ferr($errors, 'cand') ?>
  </div>

  <div class="fld">
  <label class="lbl">For which job <span class="muted">(optional)</span></label>
  <select name="job"<?= $pend ? ' disabled' : '' ?><?= bad($errors, 'job') ?>>
    <option value="">General interview</option>
    <?php foreach ($myjobs as $j): ?><option value="<?= e($j['id']) ?>"<?= $f['job'] === $j['id'] ? ' selected' : '' ?>><?= e($j['title']) ?> · <?= e($j['company']) ?></option><?php endforeach; ?>
  </select>
  <?= ferr($errors, 'job') ?>
  </div>

  <div class="fld">
  <label class="lbl">Date and time</label>
  <div class="two">
    <div><input type="date" name="date" value="<?= e($f['date']) ?>" min="<?= date('Y-m-d') ?>" required<?= bad($errors, 'date') ?>></div>
    <div><input type="time" name="time" value="<?= e($f['time']) ?>" required<?= bad($errors, 'date') ?>></div>
  </div>
  <div class="quick">
    <button type="button" data-d="<?= date('Y-m-d') ?>">Today</button>
    <button type="button" data-d="<?= date('Y-m-d', strtotime('+1 day')) ?>">Tomorrow</button>
  </div>
  <?= ferr($errors, 'date') ?>
  </div>

  <div class="fld">
  <label class="lbl">Duration</label>
  <select name="duration"<?= bad($errors, 'duration') ?>>
    <?php foreach (['15' => '15 minutes', '30' => '30 minutes', '45' => '45 minutes', '60' => '1 hour', '90' => '1.5 hours'] as $v => $l): ?>
      <option value="<?= $v ?>"<?= $f['duration'] === (string)$v ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
  </select>
  <?= ferr($errors, 'duration') ?>
  </div>

  <div class="fld full">
  <label class="lbl">Notes for the candidate <span class="muted">(optional)</span></label>
  <textarea name="notes" rows="2" maxlength="200" placeholder="e.g. Please keep your CV ready"<?= bad($errors, 'notes') ?>><?= e($f['notes']) ?></textarea>
  <?= ferr($errors, 'notes') ?>
  </div>

  <div class="hint">🔗 A meeting ID and a video link are created for you automatically. The candidate gets a notification.</div>
  <button class="btn">🎥 Create meeting &amp; schedule</button>
</form>
<script>
document.querySelectorAll('.quick button').forEach(function (b) {
  b.addEventListener('click', function () { document.querySelector('input[name=date]').value = b.dataset.d; });
});
</script>
<?php endif; ?>
<?php app_foot('interview', 0, 'hire');
