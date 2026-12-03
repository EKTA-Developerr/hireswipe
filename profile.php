<?php
require 'config.php';
require_login();
require_role('work');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'reset') {
    $uid = $_SESSION['user_id'];
    db_update(function (&$d) use ($uid) {
        $i = user_index($d, $uid);
        if ($i === null) return;
        $d['users'][$i]['swipes'] = [];
        $d['users'][$i]['applied'] = [];
        $d['users'][$i]['invites'] = [];
        $d['users'][$i]['invites_seeded'] = false;
        seed_invites($d['users'][$i]);
    });
    header('Location: profile.php?done=1');
    exit;
}

$u = current_user();
if (!profile_done($u)) { header('Location: setup.php'); exit; }
$p = $u['profile'];
function line($k, $v) { echo '<div class="kv"><span>' . e($k) . '</span><b>' . e($v) . '</b></div>'; }

app_head('Profile');
?>
<div class="prof-top">
  <?= avatar_html($u, 'avatar big') ?>
  <h1><?= e($u['name']) ?></h1>
  <div class="muted"><?= e($p['location']) ?></div>
</div>

<?php if (isset($_GET['done'])): ?><div class="success">Swipes and applications were reset.</div><?php endif; ?>

<div class="panel">
  <?php
  line('Age', $p['age']);
  line('Nationality', $p['nationality']);
  line('Qualification', $p['qualification']);
  line('Experience', $p['experience']);
  line('Expected salary', '₹' . number_format($p['salary']) . ' / month');
  line('Employment type', implode(', ', $p['emp_types']));
  line('Industries', implode(', ', $p['industries']));
  line('Email', $u['email']);
  line('Phone', $u['phone']);
  ?>
  <div class="kv"><span>CV</span><b><a href="file.php?t=cv"><?= e($p['cv_name'] ?? 'Download CV') ?></a></b></div>
</div>

<a class="btn" href="setup.php">Edit profile</a>
<form method="post" onsubmit="return confirm('Clear all swipes and applications?')">
  <?= csrf_field() ?><input type="hidden" name="action" value="reset">
  <button class="btn ghost">Reset swipes and applications</button>
</form>
<p class="center"><a href="logout.php">Log out</a></p>
<?php app_foot('profile', count($u['invites'] ?? []));
