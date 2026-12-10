<?php
/* Employer: a candidate's full profile + CV download (client doc F5, Could) */
require 'config.php';
require_login();
$u = require_role('hire');
$d = db_load();
$x = ctype_digit((string)($_GET['id'] ?? '')) ? find_user($d, 'id', $_GET['id']) : null;
if (!$x || !has_work($x)) { app_head('Candidate'); echo '<a href="hire.php" class="back">‹ Home</a><div class="empty"><div class="empty-ic">🙈</div><h3>User not found</h3></div>'; app_foot('hire', 0, 'hire'); exit; }
$p = $x['profile'];
$cv = employer_can_see_cv($d, $u['id'], $x['id']);
$src = pic_src($x);
function line($k, $v) { if ($v === '' || $v === null) return; echo '<div class="kv"><span>' . e($k) . '</span><b>' . e($v) . '</b></div>'; }
app_head($x['name']);
?>
<a href="javascript:history.back()" class="back">‹ Back</a>
<div class="prof-top">
  <?= $src ? '<img class="avatar big" src="' . e($src) . '" alt="">' : '<div class="avatar big ph">' . e(initials_of($x['name'])) . '</div>' ?>
  <h1><?= e($x['name']) ?></h1><div class="muted"><?= e($p['location']) ?></div>
</div>
<div class="panel">
  <?php
  line('Age', $p['age']); line('Nationality', $p['nationality']); line('Qualification', $p['qualification']);
  line('Experience', exp_text($p['experience'] ?? '')); line('Expected salary', money($p['salary']) . ' / month');
  line('Employment type', seeker_emp($p)); line('Industries', implode(', ', $p['industries']));
  line('Work type', $p['work_type'] ?? ''); line('Looks for', implode(', ', $p['looking_for'] ?? [])); line('About', $p['about'] ?? '');
  ?>
  <div class="kv"><span>Tickets</span><b>
    <?php foreach ($p['tickets'] ?? [] as $i => $t): ?>
      <div><?= e($t['name']) ?><?php if ($cv && !empty($t['file'])): ?> · <a href="file.php?t=ticket&u=<?= (int)$x['id'] ?>&i=<?= $i ?>">PDF</a><?php endif; ?></div>
    <?php endforeach; ?></b></div>
</div>
<?php if ($cv): ?>
  <a class="btn" href="file.php?t=cv&u=<?= (int)$x['id'] ?>">⬇ Download CV</a>
<?php else: ?>
  <div class="hint center">Show interest, invite this person, or wait for an application to download the CV.</div>
<?php endif; ?>
<?php app_foot('hire', 0, 'hire');
