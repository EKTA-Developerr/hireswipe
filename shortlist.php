<?php
require 'config.php';
require_login();
require_role('hire');
$tab = ($_GET['tab'] ?? 'selected') === 'rejected' ? 'rejected' : 'selected';

/* ---------- actions (POST then redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $sid = $_POST['id'] ?? '';
    $act = $_POST['action'] ?? '';
    $map = ['select' => 'right', 'reject' => 'left', 'remove' => 'undo'];
    if (ctype_digit((string)$sid) && isset($map[$act])) {
        $uid = $_SESSION['user_id'];
        $dir = $map[$act];
        db_update(fn(&$d) => cand_decide($d, $uid, $sid, $dir));
    }
    header('Location: shortlist.php?tab=' . ($_POST['tab'] ?? $tab));
    exit;
}

$u = current_user();
$d = db_load();
$dec = $u['cand_swipes'] ?? [];
$sel = $rej = [];
foreach ($dec as $sid => $s) {
    $x = find_user($d, 'id', $sid);
    if (!$x || !has_work($x)) continue;
    if (($s['d'] ?? '') === 'right') $sel[] = [$x, (int)$s['at']]; else $rej[] = [$x, (int)$s['at']];
}
usort($sel, fn($a, $b) => $b[1] <=> $a[1]);
usort($rej, fn($a, $b) => $b[1] <=> $a[1]);

function cand_btn($label, $action, $id, $tab, $cls = '') {
    return '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . (int)$id . '">'
         . '<input type="hidden" name="tab" value="' . e($tab) . '"><button class="btn sm ' . $cls . '">' . $label . '</button></form>';
}
function cand_row($x, $at, $tab, $buttons) {
    $p = $x['profile'];
    $src = pic_src($x);
    echo '<div class="row">';
    echo $src ? '<img class="row-pic" src="' . e($src) . '" alt="">' : '<div class="row-pic ph">' . e(initials_of($x['name'])) . '</div>';
    echo '<div class="row-main"><h3>' . e($x['name']) . ($p['age'] ? ', ' . (int)$p['age'] : '') . '</h3>';
    echo '<div class="jco">📍 ' . e($p['location']) . ' · ' . e(exp_text($p['experience'])) . '</div>';
    echo '<div class="jsal">' . e(money($p['salary'])) . ' / month expected</div>';
    echo '<div class="tags">';
    foreach ($p['industries'] as $i) echo '<span>🏢 ' . e($i) . '</span>';
    echo '</div>';
    if ($tab === 'selected') {
        echo '<div class="contact">📞 <a href="tel:' . e($x['phone'] ?? '') . '">' . e($x['phone'] ?? '') . '</a> &nbsp;·&nbsp; ✉️ <a href="mailto:' . e($x['email']) . '">' . e($x['email']) . '</a></div>';
        echo '<div class="muted sm" style="margin-top:4px">Selected ' . e(lcfirst(time_ago($at))) . '</div>';
    } else {
        echo '<div class="muted sm">Rejected ' . e(lcfirst(time_ago($at))) . '</div>';
    }
    echo '</div><div class="row-btns">' . $buttons . '</div></div>';
}

app_head('Shortlist');
?>
<a href="hire.php" class="back">‹ Home</a>
<h1 class="page-title" style="margin-top:8px">Shortlist</h1>
<div class="tabs">
  <a href="shortlist.php?tab=selected" class="<?= $tab === 'selected' ? 'on' : '' ?>">Selected<?php if ($sel): ?><b><?= count($sel) ?></b><?php endif; ?></a>
  <a href="shortlist.php?tab=rejected" class="<?= $tab === 'rejected' ? 'on' : '' ?>">Rejected<?php if ($rej): ?><b><?= count($rej) ?></b><?php endif; ?></a>
</div>

<?php if ($tab === 'selected'): ?>
  <?php if (!$sel): ?>
    <div class="empty"><div class="empty-ic">⭐</div><h3>No one selected yet</h3>
      <p>Swipe right on a candidate (or tap ✓) and they will appear here with contact details.</p>
      <a class="btn" href="hire.php">Find candidates</a></div>
  <?php endif; ?>
  <?php foreach ($sel as [$x, $at]):
    cand_row($x, $at, 'selected',
      '<a class="btn sm" href="interview_new.php?cand=' . (int)$x['id'] . '">🎥 Interview</a>'
      . '<a class="btn sm ghost" href="file.php?t=cv&u=' . (int)$x['id'] . '">⬇ CV</a>'
      . cand_btn('Reject', 'reject', $x['id'], 'selected', 'ghost danger')
      . cand_btn('Remove', 'remove', $x['id'], 'selected', 'ghost'));
  endforeach; ?>
<?php else: ?>
  <?php if (!$rej): ?>
    <div class="empty"><div class="empty-ic">🗂️</div><h3>No rejected candidates</h3><p>Candidates you swipe left will be listed here.</p>
      <a class="btn" href="hire.php">Find candidates</a></div>
  <?php endif; ?>
  <?php foreach ($rej as [$x, $at]):
    cand_row($x, $at, 'rejected',
      cand_btn('Select instead', 'select', $x['id'], 'rejected')
      . cand_btn('Back to deck', 'remove', $x['id'], 'rejected', 'ghost'));
  endforeach; ?>
<?php endif; ?>
<?php app_foot('hire', 0, 'hire');
