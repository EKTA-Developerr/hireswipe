<?php
require 'config.php';
require_login();
$u = require_role('hire');
$uid = $u['id'];

/* ---------------- actions ---------------- */
$errors = [];
$posted = isset($_GET['posted']) ? 'posted' : (isset($_GET['updated']) ? 'updated' : '');
$val = ['title' => '', 'company' => $u['company'] ?? '', 'emp_type' => '', 'industry' => '', 'workplace' => '', 'exp' => '',
        'min' => '', 'max' => '', 'location' => '', 'lat' => '', 'lng' => '', 'desc' => '', 'req' => ''];
$editId = '';

/* load a job into the form for editing */
if (isset($_GET['edit'])) {
    foreach (employer_jobs(db_load(), $uid) as $j) {
        if ($j['id'] === $_GET['edit']) {
            $editId = $j['id'];
            $val = ['title' => $j['title'], 'company' => $j['company'], 'emp_type' => $j['emp_type'], 'industry' => $j['industry'], 'workplace' => $j['workplace'],
                    'exp' => $j['exp'], 'min' => $j['min'], 'max' => $j['max'], 'location' => $j['location'], 'lat' => $j['lat'] ?? '', 'lng' => $j['lng'] ?? '',
                    'desc' => $j['desc'], 'req' => implode("\n", $j['req'])];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $act = $_POST['action'] ?? '';
    $jid = (string)($_POST['job_id'] ?? '');

    if ($act === 'toggle' || $act === 'delete') {
        db_update(function (&$d) use ($uid, $jid, $act) {
            foreach ($d['jobs'] as $k => &$j) {
                if ($j['id'] !== $jid || (string)$j['employer_id'] !== (string)$uid) continue;
                if ($act === 'toggle') $j['status'] = ($j['status'] ?? 'open') === 'open' ? 'closed' : 'open';
                else unset($d['jobs'][$k]);
                break;
            }
            $d['jobs'] = array_values($d['jobs']);
        });
        header('Location: postjob.php#myjobs');
        exit;
    }

    if ($act === 'save') {
        $editId = (string)($_POST['edit_id'] ?? '');
        foreach (array_keys($val) as $k) $val[$k] = trim((string)($_POST[$k] ?? ''));
        $len = fn($s) => preg_match_all('/./us', $s);

        if ($len($val['title']) < 2 || $len($val['title']) > 80)     $errors['title'] = 'Enter a job title (2 to 80 characters).';
        if ($len($val['company']) < 2 || $len($val['company']) > 80) $errors['company'] = 'Enter the company name (2 to 80 characters).';
        if (!in_array($val['emp_type'], JOB_EMP_TYPES(), true))      $errors['emp_type'] = 'Choose the employment type.';
        if (!in_array($val['industry'], INDUSTRIES(), true))         $errors['industry'] = 'Choose the job type.';
        if (!in_array($val['workplace'], WORKPLACES(), true))        $errors['workplace'] = 'Choose the work place.';
        if (!in_array($val['exp'], EXPERIENCES(), true))             $errors['exp'] = 'Choose the experience needed.';

        $okMin = preg_match('/^\d{1,8}$/', $val['min']) && (int)$val['min'] >= 1;
        $okMax = preg_match('/^\d{1,8}$/', $val['max']) && (int)$val['max'] <= 10000000;
        if (!$okMin) $errors['min'] = 'Enter the minimum salary.';
        if (!$okMax) $errors['max'] = 'Enter the maximum salary (up to 1,00,00,000).';
        if ($okMin && $okMax && (int)$val['max'] < (int)$val['min']) $errors['max'] = 'Maximum must be at least the minimum.';

        $lat = $lng = null;
        if ($val['workplace'] === 'Remote') {
            $val['location'] = 'Remote';
        } else {
            if ($len($val['location']) < 2 || $len($val['location']) > 120) $errors['location'] = 'Choose the job location on the map or type it.';
            if ($val['lat'] !== '' && $val['lng'] !== '') {
                if (is_numeric($val['lat']) && is_numeric($val['lng']) && abs($val['lat']) <= 90 && abs($val['lng']) <= 180) { $lat = round((float)$val['lat'], 6); $lng = round((float)$val['lng'], 6); }
                else $errors['location'] = 'The map position is not valid. Pick the place again.';
            }
        }
        if ($len($val['desc']) < 10 || $len($val['desc']) > 500) $errors['desc'] = 'Describe the job (10 to 500 characters).';
        $req = array_values(array_filter(array_map('trim', preg_split('/\R/', $val['req']))));
        if (count($req) > 5) $errors['req'] = 'Add up to 5 requirements (one per line).';
        foreach ($req as $r) if ($len($r) > 80) $errors['req'] = 'Each requirement can be up to 80 characters.';

        if (!$errors) {
            $job = ['employer_id' => $uid, 'title' => $val['title'], 'company' => $val['company'], 'emp_type' => $val['emp_type'], 'industry' => $val['industry'],
                    'workplace' => $val['workplace'], 'exp' => $val['exp'], 'min' => (int)$val['min'], 'max' => (int)$val['max'],
                    'location' => $val['location'], 'lat' => $lat, 'lng' => $lng, 'desc' => $val['desc'], 'req' => $req];
            $isEdit = false;
            db_update(function (&$d) use ($uid, $job, $editId, &$isEdit) {
                foreach ($d['jobs'] as &$j) {
                    if ($editId !== '' && $j['id'] === $editId && (string)$j['employer_id'] === (string)$uid) {
                        $j = array_merge($j, $job); $isEdit = true; break;
                    }
                }
                unset($j);
                if (!$isEdit) $d['jobs'][] = ['id' => 'e' . bin2hex(random_bytes(4)), 'status' => 'open', 'created_at' => time()] + $job;
                $i = user_index($d, $uid);                                    // remember the company name
                if ($i !== null) $d['users'][$i]['company'] = $job['company'];
            });
            header('Location: postjob.php?' . ($isEdit ? 'updated' : 'posted') . '=1#myjobs');
            exit;
        }
    }
}

$d = db_load();
$mine = array_reverse(employer_jobs($d, $uid));

function opts($list, $cur, $ph) {
    echo '<option value="">' . e($ph) . '</option>';
    foreach ($list as $o) echo '<option' . ($o === $cur ? ' selected' : '') . '>' . e($o) . '</option>';
}
function ferr($errors, $k) { return isset($errors[$k]) ? '<div class="ferr">' . e($errors[$k]) . '</div>' : ''; }
function bad($errors, $k) { return isset($errors[$k]) ? ' class="bad"' : ''; }

app_head('Post a job');
?>
<link rel="stylesheet" href="vendor/leaflet/leaflet.css">
<h1 class="page-title"><?= $editId ? 'Edit job' : 'Post a new job' ?></h1>
<?php if ($posted): ?><div class="success">✓ Job <?= $posted ?>. Job seekers can now see it and apply.</div><?php endif; ?>
<?php if ($errors): ?><div class="error">Please fix the highlighted fields.</div><?php endif; ?>

<form method="post" id="jobform" class="jobform formcard grid">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="edit_id" value="<?= e($editId) ?>">

  <div class="fld">
  <label class="lbl">Job title</label>
  <input type="text" name="title" value="<?= e($val['title']) ?>" placeholder="e.g. Sales Executive" required minlength="2" maxlength="80"<?= bad($errors, 'title') ?>>
  <?= ferr($errors, 'title') ?>
  </div>

  <div class="fld">
  <label class="lbl">Company</label>
  <input type="text" name="company" value="<?= e($val['company']) ?>" placeholder="e.g. Patel Traders" required minlength="2" maxlength="80"<?= bad($errors, 'company') ?>>
  <?= ferr($errors, 'company') ?>
  </div>

  <div class="fld">
  <label class="lbl">Employee type</label>
  <select name="emp_type" required<?= bad($errors, 'emp_type') ?>><?php opts(JOB_EMP_TYPES(), $val['emp_type'], 'Choose one'); ?></select>
  <?= ferr($errors, 'emp_type') ?>
  </div>

  <div class="fld">
  <label class="lbl">Job type <span class="muted">(industry)</span></label>
  <select name="industry" required<?= bad($errors, 'industry') ?>><?php opts(INDUSTRIES(), $val['industry'], 'Choose one'); ?></select>
  <?= ferr($errors, 'industry') ?>
  </div>

  <div class="fld">
  <label class="lbl">Work place</label>
  <select name="workplace" id="workplace" required<?= bad($errors, 'workplace') ?>><?php opts(WORKPLACES(), $val['workplace'], 'On-site, hybrid or remote'); ?></select>
  <?= ferr($errors, 'workplace') ?>
  </div>

  <div class="fld full">
  <div id="locBlock">
    <label class="lbl">📍 Job location <span class="muted">(open the map)</span></label>
    <input type="text" name="location" id="location" value="<?= e($val['location']) ?>" placeholder="Type a place or choose it on the map" maxlength="120"<?= bad($errors, 'location') ?>>
    <?= ferr($errors, 'location') ?>
    <div class="mapbar">
      <input type="text" id="mapq" placeholder="Search a place, e.g. Navrangpura Ahmedabad" autocomplete="off">
      <button type="button" class="btn sm" id="mapgo">Search</button>
    </div>
    <button type="button" class="btn sm ghost" id="mapme" style="margin-top:8px">📍 Use my current location</button>
    <div id="map"></div>
    <div class="hint" id="mapHint">Tap the map or drag the pin to set the exact location.</div>
    <input type="hidden" name="lat" id="lat" value="<?= e($val['lat']) ?>">
    <input type="hidden" name="lng" id="lng" value="<?= e($val['lng']) ?>">
  </div>
  </div>

  <div class="fld">
  <label class="lbl">Experience needed</label>
  <select name="exp" required<?= bad($errors, 'exp') ?>><?php opts(EXPERIENCES(), $val['exp'], 'Choose one'); ?></select>
  <?= ferr($errors, 'exp') ?>
  </div>

  <div class="fld">
  <label class="lbl">Expected salary <span class="muted">(₹ per month)</span></label>
  <div class="two">
    <div><input type="number" name="min" value="<?= e($val['min']) ?>" placeholder="Minimum" min="1" required<?= bad($errors, 'min') ?>><?= ferr($errors, 'min') ?></div>
    <div><input type="number" name="max" value="<?= e($val['max']) ?>" placeholder="Maximum" min="1" max="10000000" required<?= bad($errors, 'max') ?>><?= ferr($errors, 'max') ?></div>
  </div>
  </div>

  <div class="fld full">
  <label class="lbl">Job description</label>
  <textarea name="desc" rows="3" maxlength="500" placeholder="What will the person do?" required minlength="10"<?= bad($errors, 'desc') ?>><?= e($val['desc']) ?></textarea>
  <?= ferr($errors, 'desc') ?>
  </div>

  <div class="fld full">
  <label class="lbl">Requirements <span class="muted">(optional, one per line, up to 5)</span></label>
  <textarea name="req" rows="3" placeholder="12th pass&#10;Good communication"<?= bad($errors, 'req') ?>><?= e($val['req']) ?></textarea>
  <?= ferr($errors, 'req') ?>
  </div>

  <button class="btn"><?= $editId ? 'Save changes' : '➕ Post job' ?></button>
  <?php if ($editId): ?><a class="btn ghost" href="postjob.php">Cancel</a><?php endif; ?>
</form>

<h2 class="sec-title" id="myjobs">My posted jobs (<?= count($mine) ?>)</h2>
<?php if (!$mine): ?>
  <div class="empty"><div class="empty-ic">💼</div><h3>No jobs posted yet</h3><p>Fill the form above. Your job appears on job seekers' home page right away.</p></div>
<?php endif; ?>
<?php foreach ($mine as $j):
    $jv = job_from_post($j);
    $apps = job_applicants($d, $j['id']);
    $open = ($j['status'] ?? 'open') === 'open'; ?>
  <div class="row jrow">
    <div class="row-ic" style="background:<?= e($jv['color']) ?>"><?= $jv['icon'] ?></div>
    <div class="row-main">
      <h3><?= e($j['title']) ?> <span class="pill <?= $open ? 'ok' : 'off' ?>"><?= $open ? 'Open' : 'Closed' ?></span></h3>
      <div class="jco"><?= e($j['company']) ?> · <?= e($j['workplace']) ?></div>
      <div class="jco">📍 <?= e($j['location']) ?><?php if (!empty($j['lat'])): ?> · <a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($j['lat']) ?>&mlon=<?= e($j['lng']) ?>#map=16/<?= e($j['lat']) ?>/<?= e($j['lng']) ?>">view map</a><?php endif; ?></div>
      <div class="jsal"><?= e(salary_text($jv)) ?></div>
      <div class="tags"><span><?= e($j['emp_type']) ?></span><span><?= e($j['industry']) ?></span><span><?= e($j['exp']) ?></span></div>
    </div>
    <div class="row-btns">
      <a class="btn sm ghost" href="postjob.php?edit=<?= e($j['id']) ?>">Edit</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="job_id" value="<?= e($j['id']) ?>">
        <button class="btn sm ghost"><?= $open ? 'Close' : 'Reopen' ?></button></form>
      <form method="post" onsubmit="return confirm('Delete this job?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="job_id" value="<?= e($j['id']) ?>">
        <button class="btn sm ghost danger">Delete</button></form>
    </div>
    <details class="applicants" <?= $apps ? 'open' : '' ?>>
      <summary>👥 <?= count($apps) ?> applicant<?= count($apps) === 1 ? '' : 's' ?></summary>
      <?php if (!$apps): ?><div class="muted sm" style="padding:6px 0">No one has applied yet.</div><?php endif; ?>
      <?php foreach ($apps as [$x, $at]): $p = $x['profile'] ?? []; $src = pic_src($x); ?>
        <div class="app-row">
          <?= $src ? '<img class="mini" src="' . e($src) . '" alt="">' : '<div class="mini ph">' . e(initials_of($x['name'])) . '</div>' ?>
          <div class="app-main"><b><?= e($x['name']) ?></b>
            <div class="muted sm"><?= e($p['experience'] ?? '') ?> · <?= e($p['location'] ?? '') ?> · applied <?= e(lcfirst(time_ago($at))) ?></div>
            <div class="muted sm">📞 <?= e($x['phone']) ?></div></div>
          <a class="btn sm" href="interview_new.php?cand=<?= (int)$x['id'] ?>&job=<?= e($j['id']) ?>">🎥 Interview</a>
        </div>
      <?php endforeach; ?>
    </details>
  </div>
<?php endforeach; ?>

<script src="vendor/leaflet/leaflet.js"></script>
<script>
(function () {
  var wp = document.getElementById('workplace'), block = document.getElementById('locBlock');
  var locEl = document.getElementById('location'), latEl = document.getElementById('lat'), lngEl = document.getElementById('lng');
  var hint = document.getElementById('mapHint'), mapDiv = document.getElementById('map'), map = null, marker = null;

  function sync() {
    var remote = wp.value === 'Remote';
    block.style.display = remote ? 'none' : '';
    locEl.required = !remote;
    if (!remote && map) setTimeout(function () { map.invalidateSize(); }, 50);
  }
  wp.addEventListener('change', sync);

  if (!window.L) {                       // map library blocked / offline: typing still works
    mapDiv.style.display = 'none';
    document.querySelector('.mapbar').style.display = 'none';
    document.getElementById('mapme').style.display = 'none';
    hint.textContent = 'The map could not load. Please type the job location above.';
    sync(); return;
  }

  var lat0 = parseFloat(latEl.value), lng0 = parseFloat(lngEl.value), has = !isNaN(lat0) && !isNaN(lng0);
  map = L.map('map').setView(has ? [lat0, lng0] : [22.5, 79], has ? 15 : 5);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap contributors' }).addTo(map);

  function shortName(j) {
    var a = j.address || {};
    var parts = [a.suburb || a.neighbourhood || a.road, a.city || a.town || a.village || a.county, a.state].filter(Boolean);
    return (parts.length ? parts.join(', ') : (j.display_name || '')).slice(0, 120);
  }
  function setPoint(lat, lng, reverse) {
    if (!marker) {
      marker = L.marker([lat, lng], { draggable: true }).addTo(map);
      marker.on('dragend', function () { var p = marker.getLatLng(); setPoint(p.lat, p.lng, true); });
    } else marker.setLatLng([lat, lng]);
    latEl.value = lat.toFixed(6); lngEl.value = lng.toFixed(6);
    if (reverse) {
      hint.textContent = 'Finding the address...';
      fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=17&lat=' + lat + '&lon=' + lng)
        .then(function (r) { return r.json(); })
        .then(function (j) { if (j && (j.address || j.display_name)) locEl.value = shortName(j); hint.textContent = 'Pin set. You can still edit the location text.'; })
        .catch(function () { hint.textContent = 'Pin set. Type the location name above.'; });
    }
  }
  if (has) setPoint(lat0, lng0, false);
  map.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng, true); });

  function search() {
    var q = document.getElementById('mapq').value.trim();
    if (!q) return;
    hint.textContent = 'Searching...';
    fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=1&q=' + encodeURIComponent(q))
      .then(function (r) { return r.json(); })
      .then(function (list) {
        if (!list.length) { hint.textContent = 'Place not found. Try a bigger area or tap the map.'; return; }
        var r = list[0], la = parseFloat(r.lat), lo = parseFloat(r.lon);
        map.setView([la, lo], 16); setPoint(la, lo, false);
        locEl.value = shortName(r); hint.textContent = 'Found. Drag the pin to adjust.';
      }).catch(function () { hint.textContent = 'Search failed. Check your internet and try again.'; });
  }
  document.getElementById('mapgo').addEventListener('click', search);
  document.getElementById('mapq').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });
  document.getElementById('mapme').addEventListener('click', function () {
    if (!navigator.geolocation) { hint.textContent = 'Your browser cannot share location.'; return; }
    hint.textContent = 'Getting your location...';
    navigator.geolocation.getCurrentPosition(function (p) {
      map.setView([p.coords.latitude, p.coords.longitude], 16); setPoint(p.coords.latitude, p.coords.longitude, true);
    }, function () { hint.textContent = 'Location permission denied. Search or tap the map instead.'; });
  });
  sync();
  window.__jobMap = { map: map, setPoint: setPoint };       // handy for testing
})();
</script>
<?php app_foot('postjob', 0, 'hire');
