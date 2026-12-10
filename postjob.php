<?php
/* Employer: Post Job tab (client doc G1-G8): post, edit and delete jobs; see applicants */
require 'config.php';
require_login();
$u = require_role('hire');
$uid = $u['id'];
$emp = $u['employer'];
$flash = flash_get();

$blank = ['title' => '', 'emp_type' => '', 'exp' => '', 'salary' => '', 'location' => '', 'lat' => '', 'lng' => '', 'job_type' => '', 'workplace' => '', 'desc' => '', 'req' => ''];
$val = $blank; $errors = []; $editId = '';
$d = db_load();

/* load a job into the form for editing */
if (isset($_GET['edit'])) {
    foreach (employer_jobs($d, $uid) as $j) if ($j['id'] === $_GET['edit']) {
        $editId = $j['id'];
        $val = ['title' => $j['title'], 'emp_type' => $j['emp_type'] ?? '', 'exp' => $j['exp_years'] ?? '', 'salary' => number_format((int)($j['salary'] ?? $j['min'] ?? 0)),
                'location' => $j['location'], 'lat' => $j['lat'] ?? '', 'lng' => $j['lng'] ?? '', 'job_type' => $j['job_type'] ?? '', 'workplace' => $j['workplace'] ?? '',
                'desc' => $j['desc'] ?? '', 'req' => implode("\n", $j['req'] ?? [])];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $act = $_POST['action'] ?? '';
    $jid = (string)($_POST['job_id'] ?? '');

    if ($act === 'toggle' || $act === 'delete') {
        db_update(function (&$dd) use ($uid, $jid, $act) {
            foreach ($dd['jobs'] as &$j) {
                if ($j['id'] !== $jid || (string)$j['employer_id'] !== (string)$uid) continue;
                if ($act === 'toggle') $j['status'] = ($j['status'] ?? 'open') === 'open' ? 'closed' : 'open';
                else { $j['deleted'] = true; $j['deleted_at'] = time(); }            // soft delete: hidden everywhere, kept in the database
                break;
            }
        });
        if ($act === 'delete') flash_set('Job deleted.');
        header('Location: ' . (($_POST['back'] ?? '') === 'search' ? 'search.php?tab=job' : 'postjob.php#myjobs'));
        exit;
    }
    if ($act === 'interest') {                                                         // employer shows interest in an applicant
        $sid = (string)($_POST['sid'] ?? '');
        db_update(fn(&$dd) => employer_show_interest($dd, $uid, $sid, $jid));
        header('Location: postjob.php#myjobs');
        exit;
    }
    if ($act === 'save') {
        $editId = (string)($_POST['edit_id'] ?? '');
        foreach (array_keys($blank) as $k) $val[$k] = trim((string)($_POST[$k] ?? ''));
        if ($m = v_plain($val['title'], 'job title')) $errors['title'] = $m;
        if (!in_array($val['emp_type'], JOB_EMP_TYPES(), true)) $errors['emp_type'] = 'Enter a valid employment type.';
        if (!in_array($val['job_type'], JOB_TYPES(), true)) $errors['job_type'] = 'Enter a valid job type.';
        if (!in_array($val['workplace'], WORKPLACES(), true)) $errors['workplace'] = 'Enter a valid workplace type.';
        if (!v_whole($val['exp']) || (int)$val['exp'] > 60) $errors['exp'] = 'Enter a valid experience.';
        $salary = str_replace([',', ' '], '', $val['salary']);                           // 30,000 is allowed; the number is what is saved
        if (!v_whole($salary) || (int)$salary < 1 || (int)$salary > 100000000) $errors['salary'] = 'Enter a valid salary.';
        if (preg_match_all('/./us', $val['location']) < 2 || preg_match_all('/./us', $val['location']) > 255) $errors['location'] = 'Enter a valid location.';
        $ll = v_latlng($val['lat'], $val['lng']);
        if ($ll === false) $errors['location'] = 'Enter a valid location.';
        $len = preg_match_all('/./us', $val['desc']);
        if ($len < 10) $errors['desc'] = 'Enter a valid description.'; elseif ($len > 500) $errors['desc'] = 'Character limit reached.';
        $req = array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/', $val['req'])))), 0, 5);

        if (!$errors) {
            $isEdit = false; $newJob = null;
            db_update(function (&$dd) use ($uid, $emp, $val, $salary, $ll, $req, $editId, &$isEdit, &$newJob) {
                $job = ['employer_id' => $uid, 'title' => $val['title'], 'company' => $emp['company'], 'emp_type' => $val['emp_type'], 'job_type' => $val['job_type'],
                        'workplace' => $val['workplace'], 'exp_years' => (int)$val['exp'], 'salary' => (int)$salary, 'location' => $val['location'], 'lat' => $ll[0], 'lng' => $ll[1],
                        'desc' => $val['desc'], 'req' => $req, 'industry' => $emp['industry']];
                foreach ($dd['jobs'] as &$j)
                    if ($editId !== '' && $j['id'] === $editId && (string)$j['employer_id'] === (string)$uid && empty($j['deleted'])) { $j = array_merge($j, $job); $isEdit = true; break; }
                unset($j);
                if (!$isEdit) {
                    $newJob = ['id' => 'e' . bin2hex(random_bytes(4)), 'status' => 'open', 'deleted' => false, 'created_at' => time()] + $job;
                    $dd['jobs'][] = $newJob;
                    foreach ($dd['users'] as $x) {                                      // tell job seekers whose industries match
                        if (!has_work($x) || (string)$x['id'] === (string)$uid || !in_array($job['industry'], $x['profile']['industries'] ?? [], true)) continue;
                        notify($dd, $x['id'], 'work', 'relevant', 'New job: ' . $job['title'], $job['company'] . ' · ' . $job['location'] . ' · ' . salary_text($job + ['min' => 0]),
                               ['type' => 'pic', 'url' => logo_src(find_user($dd, 'id', $uid)), 'text' => $job['company']]);
                    }
                }
            });
            flash_set($isEdit ? 'Job updated successfully!' : 'Job created successfully!');
            header('Location: postjob.php' . ($isEdit ? '#myjobs' : ''));
            exit;
        }
    }
}

$mine = array_reverse(employer_jobs($d, $uid));
function opts($list, $cur, $ph) {
    echo '<option value="">' . e($ph) . '</option>';
    foreach ($list as $o) echo '<option' . ($o === $cur ? ' selected' : '') . '>' . e($o) . '</option>';
}
function ferr($errors, $k) { return isset($errors[$k]) ? '<div class="ferr">' . e($errors[$k]) . '</div>' : ''; }
function bad($errors, $k) { return isset($errors[$k]) ? ' class="bad"' : ''; }

app_head($editId ? 'Edit Job Details' : 'Post a job');
?>
<link rel="stylesheet" href="vendor/leaflet/leaflet.css">
<h1 class="page-title"><?= $editId ? 'Edit Job Details' : 'Post a new job' ?></h1>
<?php if ($flash): ?><div class="success">✓ <?= e($flash) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="error">Please fix the highlighted fields.</div><?php endif; ?>

<form method="post" id="jobform" class="jobform formcard grid" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="edit_id" value="<?= e($editId) ?>">

  <div class="fld">
  <label class="lbl">Job title</label>
  <input type="text" name="title" value="<?= e($val['title']) ?>" placeholder="e.g. Sales Executive" required maxlength="255"<?= bad($errors, 'title') ?>>
  <?= ferr($errors, 'title') ?>
  </div>

  <div class="fld">
  <label class="lbl">Company name</label>
  <input type="text" value="<?= e($emp['company']) ?>" readonly class="ro" title="Taken from your employer profile">
  <div class="hint">Taken from your company profile.</div>
  </div>

  <div class="fld">
  <label class="lbl">Employment type</label>
  <select name="emp_type" required<?= bad($errors, 'emp_type') ?>><?php opts(JOB_EMP_TYPES(), $val['emp_type'], 'Choose one'); ?></select>
  <?= ferr($errors, 'emp_type') ?>
  </div>

  <div class="fld">
  <label class="lbl">Job type</label>
  <select name="job_type" required<?= bad($errors, 'job_type') ?>><?php opts(JOB_TYPES(), $val['job_type'], 'Choose one'); ?></select>
  <?= ferr($errors, 'job_type') ?>
  </div>

  <div class="fld">
  <label class="lbl">Workplace type</label>
  <select name="workplace" id="workplace" required<?= bad($errors, 'workplace') ?>><?php opts(WORKPLACES(), $val['workplace'], 'On-site, hybrid or remote'); ?></select>
  <?= ferr($errors, 'workplace') ?>
  </div>

  <div class="fld">
  <label class="lbl">Experience required <span class="muted">(years)</span></label>
  <input type="number" name="exp" value="<?= e($val['exp']) ?>" min="0" max="60" placeholder="e.g. 2" required<?= bad($errors, 'exp') ?>>
  <?= ferr($errors, 'exp') ?>
  </div>

  <div class="fld">
  <label class="lbl">Expected salary <span class="muted">(<?= CURRENCY ?> per month)</span></label>
  <input type="text" inputmode="numeric" name="salary" id="salary" value="<?= e($val['salary']) ?>" placeholder="e.g. 30,000" required<?= bad($errors, 'salary') ?>>
  <?= ferr($errors, 'salary') ?>
  </div>

  <div class="fld full">
  <label class="lbl">📍 Job location <span class="muted">(address and map pin)</span></label>
  <?= fld_map($val['location'], $val['lat'], $val['lng'], $errors) ?>
  </div>

  <div class="fld full">
  <label class="lbl">Job description</label>
  <textarea name="desc" rows="3" maxlength="500" placeholder="What will the person do?" required minlength="10"<?= bad($errors, 'desc') ?>><?= e($val['desc']) ?></textarea>
  <?= ferr($errors, 'desc') ?>
  </div>

  <div class="fld full">
  <label class="lbl">Requirements <span class="muted">(optional, one per line, up to 5)</span></label>
  <textarea name="req" rows="3" placeholder="12th pass&#10;Good communication"><?= e($val['req']) ?></textarea>
  </div>

  <button class="btn"><?= $editId ? 'Update Job' : '➕ Post job' ?></button>
  <?php if ($editId): ?><a class="btn ghost" href="postjob.php">Cancel</a><?php endif; ?>
</form>

<h2 class="sec-title" id="myjobs">My posted jobs (<?= count($mine) ?>)</h2>
<?php if (!$mine): ?>
  <div class="empty"><div class="empty-ic">💼</div><h3>No data found</h3><p>Fill the form above. Your job appears on job seekers' home page right away.</p></div>
<?php endif; ?>
<?php foreach ($mine as $j):
    $jv = job_from_post($j, $d);
    $apps = job_applicants($d, $j['id']);
    $open = ($j['status'] ?? 'open') === 'open'; ?>
  <div class="row jrow">
    <div class="row-ic" style="background:<?= e($jv['color']) ?>"><?= $jv['logo'] ? '<img src="' . e($jv['logo']) . '" alt="" class="row-logo">' : $jv['icon'] ?></div>
    <div class="row-main">
      <h3><?= e($j['title']) ?> <span class="pill <?= $open ? 'ok' : 'off' ?>"><?= $open ? 'Open' : 'Closed' ?></span></h3>
      <div class="jco"><?= e($j['company']) ?> · <?= e($j['workplace'] ?? '') ?></div>
      <div class="jco">📍 <?= e($j['location']) ?><?php if (!empty($j['lat'])): ?> · <a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($j['lat']) ?>&mlon=<?= e($j['lng']) ?>#map=16/<?= e($j['lat']) ?>/<?= e($j['lng']) ?>">view map</a><?php endif; ?></div>
      <div class="jsal"><?= e(salary_text($jv)) ?></div>
      <div class="tags"><span><?= e($jv['type']) ?></span><span><?= e($jv['job_type']) ?></span><span><?= e($jv['exp']) ?></span></div>
    </div>
    <div class="row-btns">
      <a class="btn sm ghost" href="postjob.php?edit=<?= e($j['id']) ?>">Edit</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="job_id" value="<?= e($j['id']) ?>">
        <button class="btn sm ghost"><?= $open ? 'Close' : 'Reopen' ?></button></form>
      <form method="post" onsubmit="return confirm('Are you sure you want to delete this job?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="job_id" value="<?= e($j['id']) ?>">
        <button class="btn sm ghost danger">Delete</button></form>
    </div>
    <details class="applicants" <?= $apps ? 'open' : '' ?>>
      <summary>👥 <?= count($apps) ?> applicant<?= count($apps) === 1 ? '' : 's' ?></summary>
      <?php if (!$apps): ?><div class="muted sm" style="padding:6px 0">No one has applied yet.</div><?php endif; ?>
      <?php foreach ($apps as [$x, $at, $app]): $p = $x['profile'] ?? []; $src = pic_src($x); ?>
        <div class="app-row">
          <?= $src ? '<img class="mini" src="' . e($src) . '" alt="">' : '<div class="mini ph">' . e(initials_of($x['name'])) . '</div>' ?>
          <div class="app-main"><b><a href="candidate.php?id=<?= (int)$x['id'] ?>"><?= e($x['name']) ?></a></b>
            <div class="muted sm"><?= e(exp_text($p['experience'] ?? '')) ?> · <?= e($p['location'] ?? '') ?> · applied <?= e(lcfirst(time_ago($at))) ?></div>
            <div class="muted sm">📞 <?= e($x['phone'] ?? '') ?></div></div>
          <?php if (!empty($app['employer_interested'])): ?>
            <a class="btn sm" href="interview.php">🎥 Interview ready</a>
          <?php else: ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="interest"><input type="hidden" name="job_id" value="<?= e($j['id']) ?>"><input type="hidden" name="sid" value="<?= (int)$x['id'] ?>">
              <button class="btn sm">✓ Interested</button></form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </details>
  </div>
<?php endforeach; ?>

<script src="vendor/leaflet/leaflet.js"></script>
<script src="mapfield.js"></script>
<script>
(function () {                      // salary: numbers only, shown with thousand separators (30,000)
  var s = document.getElementById('salary');
  function fmt() { var n = s.value.replace(/\D/g, '').slice(0, 9); s.value = n ? Number(n).toLocaleString('en-IN') : ''; }
  s.addEventListener('input', fmt); fmt();
})();
</script>
<?php app_foot('postjob', 0, 'hire');
