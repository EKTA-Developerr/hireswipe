<?php
require 'config.php';
require_login();
$u = require_role('work', false);
$p = $u['profile'];
$d = db_load();
$flash = flash_get();
if (($_SERVER['REQUEST_METHOD'] === 'POST') && csrf_ok() && ($_POST['action'] ?? '') === 'reset') {
    $uid = $u['id'];
    db_update(function (&$dd) use ($uid) {
        $i = user_index($dd, $uid);
        $dd['users'][$i]['swipes'] = [];
        foreach ($dd['applications'] as $k => $a) if ((string)$a['seeker_id'] === (string)$uid && empty($a['applied'])) unset($dd['applications'][$k]);
        $dd['applications'] = array_values($dd['applications']);
    });
    flash_set('Your skipped and liked jobs were reset.');
    header('Location: profile.php');
    exit;
}
function line($k, $v) { if ($v === '' || $v === null) return; echo '<div class="kv"><span>' . e($k) . '</span><b>' . e($v) . '</b></div>'; }

app_head('Profile');
profile_header($u, $flash);
?>
<div class="panel">
  <?php
  line('Age', $p['age']);
  line('Location', $p['location']);
  line('Nationality', $p['nationality']);
  line('Qualification', $p['qualification']);
  line('Tickets', implode(', ', array_map(fn($t) => $t['name'], $p['tickets'] ?? [])));
  line('Experience', exp_text($p['experience'] ?? ''));
  line('Expected salary', money($p['salary']) . ' / month');
  line('Employment type', seeker_emp($p));
  line('Industries', implode(', ', $p['industries']));
  line('Work type', $p['work_type'] ?? '');
  line('Looks for', implode(', ', $p['looking_for'] ?? []));
  line('About', $p['about'] ?? '');
  line('Email', $u['email']);
  line('Phone', $u['phone'] ?? '');
  ?>
  <div class="kv"><span>CV</span><b><a href="file.php?t=cv"><?= e($p['cv_name'] ?? 'Download CV') ?></a> <small class="muted">(<?= e(file_size_text((int)($p['cv_size'] ?? 0))) ?>)</small></b></div>
</div>
<form method="post" action="profile_media.php" enctype="multipart/form-data" class="cvform">
  <?= csrf_field() ?><input type="hidden" name="action" value="cv">
  <label class="btn ghost">📄 Update CV<input type="file" name="cv" accept="application/pdf,.pdf" hidden onchange="this.form.submit()"></label>
</form>
<?php profile_menu(); ?>
<form method="post" onsubmit="return confirm('Reset your skipped and liked jobs?')">
  <?= csrf_field() ?><input type="hidden" name="action" value="reset">
  <button class="btn ghost">Reset skipped jobs</button>
</form>
<?php app_foot('profile', pending_invites($d, $u['id']));
