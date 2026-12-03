<?php
require 'config.php';
require_login();
require_role('work');
$me   = current_user();
$p    = $me['profile'] ?? [];
$errors = [];
$stepOf = ['name'=>1,'age'=>1,'location'=>1,'nationality'=>1,'qualification'=>2,'experience'=>2,
           'salary'=>3,'emp_types'=>3,'industries'=>3,'picture'=>4,'cv'=>4];

$val = [
  'name'          => $p['name'] ?? $me['name'],
  'age'           => $p['age'] ?? '',
  'location'      => $p['location'] ?? '',
  'nationality'   => $p['nationality'] ?? '',
  'qualification' => $p['qualification'] ?? '',
  'experience'    => $p['experience'] ?? '',
  'salary'        => $p['salary'] ?? '',
  'emp_types'     => $p['emp_types'] ?? [],
  'industries'    => $p['industries'] ?? [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
        $errors['picture'] = 'Your files are too big. Keep each file under 2 MB.';
    } elseif (!csrf_ok()) {
        $errors['name'] = 'Your session expired. Please submit again.';
    } else {
        $val['name']          = trim($_POST['name'] ?? '');
        $val['age']           = trim($_POST['age'] ?? '');
        $val['location']      = trim($_POST['location'] ?? '');
        $val['nationality']   = trim($_POST['nationality'] ?? '');
        $val['qualification'] = $_POST['qualification'] ?? '';
        $val['experience']    = $_POST['experience'] ?? '';
        $val['salary']        = trim($_POST['salary'] ?? '');
        $val['emp_types']     = array_values(array_intersect(EMP_TYPES(),  (array)($_POST['emp_types'] ?? [])));
        $val['industries']    = array_values(array_intersect(INDUSTRIES(), (array)($_POST['industries'] ?? [])));

        if (strlen($val['name']) < 2 || strlen($val['name']) > 80)                          $errors['name'] = 'Enter your full name.';
        if (!ctype_digit($val['age']) || $val['age'] < 16 || $val['age'] > 70)              $errors['age'] = 'Age must be between 16 and 70.';
        if (strlen($val['location']) < 2 || strlen($val['location']) > 100)                $errors['location'] = 'Enter your city or area.';
        if (strlen($val['nationality']) < 2 || strlen($val['nationality']) > 60)           $errors['nationality'] = 'Enter your nationality.';
        if (!in_array($val['qualification'], QUALIFICATIONS(), true))                       $errors['qualification'] = 'Choose your qualification.';
        if (!in_array($val['experience'], EXPERIENCES(), true))                             $errors['experience'] = 'Choose your experience.';
        if (!ctype_digit($val['salary']) || $val['salary'] < 1 || $val['salary'] > 10000000) $errors['salary'] = 'Enter your expected monthly salary in numbers.';
        if (!$val['emp_types'])                                                             $errors['emp_types'] = 'Pick at least one employment type.';
        if (!$val['industries'])                                                            $errors['industries'] = 'Pick at least one industry.';
        elseif (count($val['industries']) > 5)                                              $errors['industries'] = 'Pick up to 5 industries.';

        [$pic, $perr]        = save_upload($_FILES['picture'] ?? null, ['jpg', 'jpeg', 'png', 'webp'], 'Picture');
        [$cv, $cerr, $cvorig] = save_upload($_FILES['cv'] ?? null, ['pdf', 'doc', 'docx'], 'CV');
        if ($perr) $errors['picture'] = $perr; elseif (!$pic && empty($p['picture'])) $errors['picture'] = 'Add a profile picture.';
        if ($cerr) $errors['cv']      = $cerr; elseif (!$cv  && empty($p['cv']))      $errors['cv']      = 'Upload your CV.';

        if (!$errors) {
            $old = $p;
            $profile = [
              'name' => $val['name'], 'age' => (int)$val['age'], 'location' => $val['location'], 'nationality' => $val['nationality'],
              'qualification' => $val['qualification'], 'experience' => $val['experience'], 'salary' => (int)$val['salary'],
              'emp_types' => $val['emp_types'], 'industries' => $val['industries'],
              'picture' => $pic ?: $old['picture'], 'cv' => $cv ?: $old['cv'], 'cv_name' => $cv ? $cvorig : ($old['cv_name'] ?? 'CV'),
              'updated' => time(),
            ];
            $uid = $_SESSION['user_id'];
            db_update(function (&$d) use ($uid, $profile) {
                $i = user_index($d, $uid);
                $d['users'][$i]['profile'] = $profile;
                $d['users'][$i]['name'] = $profile['name'];
                $d['users'][$i]['profile_done'] = true;
                seed_invites($d['users'][$i]);
            });
            if ($pic && !empty($old['picture'])) @unlink(upload_dir() . '/' . $old['picture']);
            if ($cv  && !empty($old['cv']))      @unlink(upload_dir() . '/' . $old['cv']);
            header('Location: home.php');
            exit;
        }
        // files saved before a validation error are not kept
        if ($pic) @unlink(upload_dir() . '/' . $pic);
        if ($cv)  @unlink(upload_dir() . '/' . $cv);
    }
}
$start = $errors ? min(array_map(fn($k) => $stepOf[$k], array_keys($errors))) : 1;
$hasPic = !empty($p['picture']);
$hasCv  = !empty($p['cv']);
function opts($list, $cur) { foreach ($list as $o) echo '<option' . ($o === $cur ? ' selected' : '') . '>' . e($o) . '</option>'; }
function chips($name, $list, $cur) {
    foreach ($list as $o)
        echo '<label class="chip"><input type="checkbox" name="' . $name . '[]" value="' . e($o) . '"' . (in_array($o, $cur, true) ? ' checked' : '') . '><span>' . e($o) . '</span></label>';
}

app_head('Set up your profile');
?>
<div class="wiz-top">
  <a href="logout.php" class="back">‹ Log out</a>
  <span id="stepLabel" class="muted">Step 1 of 4</span>
</div>
<div class="bar"><i id="bar"></i></div>
<div class="wsteps" id="wsteps">
  <span><i>1</i><em>About you</em></span><span><i>2</i><em>Education</em></span>
  <span><i>3</i><em>Preferences</em></span><span><i>4</i><em>Photo &amp; CV</em></span>
</div>

<?php if ($errors): ?>
  <div class="error"><?php foreach ($errors as $m) echo '<div>' . e($m) . '</div>'; ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" id="wiz" novalidate>
  <?= csrf_field() ?>

  <section class="wstep">
    <h1>About you</h1>
    <p class="lead">Employers see this first.</p>
    <div class="wfields cols2">
      <div class="fld"><label class="lbl">Full name</label>
      <input type="text" name="name" value="<?= e($val['name']) ?>" placeholder="e.g. Ekta Patel" required minlength="2" maxlength="80"></div>
      <div class="fld"><label class="lbl">Age</label>
      <input type="number" name="age" value="<?= e($val['age']) ?>" placeholder="e.g. 24" min="16" max="70" required></div>
      <div class="fld"><label class="lbl">Location</label>
      <input type="text" name="location" value="<?= e($val['location']) ?>" placeholder="City, e.g. Ahmedabad" required maxlength="100"></div>
      <div class="fld"><label class="lbl">Nationality</label>
      <input type="text" name="nationality" list="nat" value="<?= e($val['nationality']) ?>" placeholder="Start typing..." required maxlength="60">
      <datalist id="nat"><?php foreach (NATIONALITIES() as $n) echo '<option value="' . e($n) . '">'; ?></datalist></div>
    </div>
  </section>

  <section class="wstep">
    <h1>Education and experience</h1>
    <p class="lead">So we can match you with the right jobs.</p>
    <div class="wfields cols2">
      <div class="fld"><label class="lbl">Highest qualification</label>
      <select name="qualification" required><option value="">Choose one</option><?php opts(QUALIFICATIONS(), $val['qualification']); ?></select></div>
      <div class="fld"><label class="lbl">Work experience</label>
      <select name="experience" required><option value="">Choose one</option><?php opts(EXPERIENCES(), $val['experience']); ?></select></div>
    </div>
  </section>

  <section class="wstep">
    <h1>What are you looking for?</h1>
    <p class="lead">We show jobs that fit these first.</p>
    <div class="wfields">
    <label class="lbl">Expected salary (₹ per month)</label>
    <input type="number" name="salary" value="<?= e($val['salary']) ?>" placeholder="e.g. 25000" min="1" required>
    <label class="lbl">Employment type</label>
    <div class="chips" data-min="1" data-msg="Pick at least one employment type."><?php chips('emp_types', EMP_TYPES(), $val['emp_types']); ?></div>
    <label class="lbl">Industries <span class="muted">(up to 5)</span></label>
    <div class="chips" data-min="1" data-max="5" data-msg="Pick at least one industry."><?php chips('industries', INDUSTRIES(), $val['industries']); ?></div>
    </div>
  </section>

  <section class="wstep">
    <h1>Photo and CV</h1>
    <p class="lead">JPG, PNG or WEBP for the photo. PDF, DOC or DOCX for the CV. Max 2 MB each.</p>
    <div class="wfields cols2">
      <div class="fld"><label class="lbl">Profile photo</label>
    <div class="pic-pick">
      <img id="preview" class="avatar big" alt="" <?= $hasPic ? 'src="file.php?t=pic&v=' . (int)($p['updated'] ?? 0) . '"' : 'style="display:none"' ?>>
      <div id="previewPh" class="avatar big ph" <?= $hasPic ? 'style="display:none"' : '' ?>>📷</div>
      <input type="file" name="picture" id="picture" accept="image/png,image/jpeg,image/webp" <?= $hasPic ? '' : 'required' ?>>
    </div>
      </div>
      <div class="fld">
    <label class="lbl">CV / Resume</label>
    <input type="file" name="cv" id="cv" accept=".pdf,.doc,.docx" <?= $hasCv ? '' : 'required' ?>>
    <?php if ($hasCv): ?><div class="hint">Current CV: <?= e($p['cv_name'] ?? 'CV') ?>. Choose a file only if you want to replace it.</div><?php endif; ?>
      </div>
    </div>
  </section>

  <div class="hint warn" id="chipMsg"></div>
  <div class="wiz-btns">
    <button type="button" class="btn ghost" id="prev">Back</button>
    <button type="button" class="btn" id="next">Next</button>
    <button type="submit" class="btn" id="finish">Save and find jobs</button>
  </div>
</form>

<script>
const START = <?= (int)$start ?>;
const form = document.getElementById('wiz');
const steps = [...form.querySelectorAll('.wstep')];
let cur = START;

function show(n) {
  cur = n;
  steps.forEach((s, i) => s.style.display = (i === n - 1) ? 'block' : 'none');
  document.getElementById('bar').style.width = (n * 25) + '%';
  document.getElementById('stepLabel').textContent = 'Step ' + n + ' of 4';
  document.getElementById('prev').style.display   = n > 1 ? '' : 'none';
  document.getElementById('next').style.display   = n < 4 ? '' : 'none';
  document.getElementById('finish').style.display = n === 4 ? '' : 'none';
  document.querySelectorAll('#wsteps span').forEach((el, i) => { el.className = i === n - 1 ? 'on' : (i < n - 1 ? 'done' : ''); });
  window.scrollTo(0, 0);
}
function validStep(n) {
  const box = steps[n - 1];
  const msg = document.getElementById('chipMsg');
  msg.textContent = '';
  for (const el of box.querySelectorAll('input:not([type=checkbox]), select')) {
    if (!el.checkValidity()) { show(n); msg.textContent = (el.name === 'picture' ? 'Picture: ' : el.name === 'cv' ? 'CV: ' : '') + el.validationMessage; try { el.reportValidity(); } catch (x) {} return false; }
  }
  for (const g of box.querySelectorAll('.chips')) {
    const c = g.querySelectorAll('input:checked').length;
    if (c < +g.dataset.min) { msg.textContent = g.dataset.msg; return false; }
  }
  return true;
}
document.getElementById('next').onclick = () => { if (validStep(cur)) show(cur + 1); };
document.getElementById('prev').onclick = () => show(cur - 1);
form.addEventListener('keydown', e => {
  if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); if (cur < 4) document.getElementById('next').click(); }
});
form.addEventListener('submit', e => {
  for (let n = 1; n <= 4; n++) if (!validStep(n)) { e.preventDefault(); return; }
});
// max 5 industries
form.querySelectorAll('.chips[data-max] input').forEach(cb => cb.addEventListener('change', () => {
  const g = cb.closest('.chips');
  if (g.querySelectorAll('input:checked').length > +g.dataset.max) {
    cb.checked = false;
    document.getElementById('chipMsg').textContent = 'You can pick up to ' + g.dataset.max + '.';
  }
}));
// clear old message when a chip changes
form.querySelectorAll('.chips input').forEach(cb => cb.addEventListener('change', () => { document.getElementById('chipMsg').textContent = ''; }));
// picture preview
document.getElementById('picture').addEventListener('change', function () {
  const f = this.files[0]; if (!f) return;
  const img = document.getElementById('preview');
  img.src = URL.createObjectURL(f); img.style.display = ''; document.getElementById('previewPh').style.display = 'none';
});
show(START);
</script>
<?php app_foot();
