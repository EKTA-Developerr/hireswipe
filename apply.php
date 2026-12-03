<?php
require 'config.php';
require_login();
require_role('work');
$tab = $_GET['tab'] ?? 'invites';
if (!in_array($tab, ['invites', 'applied', 'more'], true)) $tab = 'invites';

/* ---------- actions (POST then redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $job = job_by_id($_POST['job_id'] ?? '');
    $act = $_POST['action'] ?? '';
    $uid = $_SESSION['user_id'];
    $msg = '';
    if ($job) {
        db_update(function (&$d) use ($uid, $job, $act, &$msg) {
            $i = user_index($d, $uid);
            if ($i === null) return;
            $u = &$d['users'][$i];
            if ($act === 'accept')  { apply_to($u, $job['id'], 'invitation'); $msg = 'Applied to ' . $job['title']; }
            if ($act === 'apply')   { apply_to($u, $job['id'], 'more');       $msg = 'Applied to ' . $job['title']; }
            if ($act === 'decline') {
                $u['invites'] = array_values(array_filter($u['invites'] ?? [], fn($iv) => $iv['job_id'] !== $job['id']));
                $msg = 'Invitation declined';
            }
            if ($act === 'withdraw') {
                $u['applied'] = array_values(array_filter($u['applied'] ?? [], fn($a) => $a['job_id'] !== $job['id']));
                unset($u['swipes'][$job['id']]);
                $msg = 'Application withdrawn';
            }
        });
    }
    $to = $_POST['tab'] ?? $tab;
    $ind = (string)($_POST['industry'] ?? '');
    header('Location: apply.php?tab=' . urlencode($to) . ($ind !== '' ? '&industry=' . urlencode($ind) : '') . '&msg=' . urlencode($msg));
    exit;
}

$u = current_user();
if (!profile_done($u)) { header('Location: setup.php'); exit; }
$p = $u['profile'];
$invites = $u['invites'] ?? [];
$applied = array_reverse($u['applied'] ?? []);
$msg = $_GET['msg'] ?? '';

$industry = $_GET['industry'] ?? '';
$more = [];
foreach (all_jobs() as $j) {
    if (has_applied($u, $j['id'])) continue;
    if ($industry !== '' && $j['industry'] !== $industry) continue;
    $more[] = $j;
}
usort($more, fn($a, $b) => match_score($b, $p) <=> match_score($a, $p));

function job_row($j, $extraTop = '', $body = '', $buttons = '') {
    echo '<div class="row">';
    echo '<div class="row-ic" style="background:' . e($j['color']) . '">' . $j['icon'] . '</div>';
    echo '<div class="row-main">' . $extraTop;
    echo '<h3>' . e($j['title']) . '</h3>';
    echo '<div class="jco">' . e($j['company']) . ', ' . e($j['location']) . '</div>';
    echo '<div class="jsal">' . e(salary_text($j)) . '</div>';
    echo $body . '</div>';
    if ($buttons) echo '<div class="row-btns">' . $buttons . '</div>';
    echo '</div>';
}
function post_btn($label, $action, $jobId, $tab, $cls = '', $confirm = '') {
    global $industry;
    return '<form method="post"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>' . csrf_field()
         . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="job_id" value="' . e($jobId) . '">'
         . '<input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="industry" value="' . e($industry) . '"><button class="btn sm ' . $cls . '">' . $label . '</button></form>';
}

app_head('Apply');
?>
<h1 class="page-title">Apply</h1>

<div class="tabs">
  <a href="apply.php?tab=invites" class="<?= $tab === 'invites' ? 'on' : '' ?>">Invitations<?php if ($invites): ?><b><?= count($invites) ?></b><?php endif; ?></a>
  <a href="apply.php?tab=applied" class="<?= $tab === 'applied' ? 'on' : '' ?>">Applied<?php if ($applied): ?><b><?= count($applied) ?></b><?php endif; ?></a>
  <a href="apply.php?tab=more"    class="<?= $tab === 'more'    ? 'on' : '' ?>">More jobs</a>
</div>

<?php if ($msg): ?><div class="success"><?= e($msg) ?></div><?php endif; ?>

<?php if ($tab === 'invites'): ?>
  <?php if (!$invites): ?>
    <div class="empty"><div class="empty-ic">📭</div><h3>No invitations right now</h3>
      <p>When a company invites you to apply, it will show up here.</p>
      <a class="btn" href="home.php">Keep swiping</a></div>
  <?php endif; ?>
  <?php foreach ($invites as $iv): $j = job_by_id($iv['job_id']); if (!$j) continue;
    job_row($j,
      '<div class="pill inv">Invited you · ' . e(date('d M', $iv['at'])) . '</div>',
      '<p class="note">' . e($j['company']) . ' liked your profile and invited you to apply for this role.</p>',
      post_btn('Accept and apply', 'accept', $j['id'], 'invites') . post_btn('Decline', 'decline', $j['id'], 'invites', 'ghost'));
  endforeach; ?>

<?php elseif ($tab === 'applied'): ?>
  <?php if (!$applied): ?>
    <div class="empty"><div class="empty-ic">🗂️</div><h3>You haven't applied yet</h3>
      <p>Swipe right on a job, or accept an invitation, and it will appear here.</p>
      <a class="btn" href="home.php">Find jobs</a></div>
  <?php endif; ?>
  <?php foreach ($applied as $a): $j = job_by_id($a['job_id']); if (!$j) continue;
    $src = ['swipe' => 'Swiped right', 'invitation' => 'From invitation', 'more' => 'From more jobs'][$a['source']] ?? 'Applied';
    job_row($j,
      '<div class="pill ok">Applied · ' . e(date('d M Y', $a['at'])) . '</div>',
      '<div class="muted sm">' . e($src) . '</div>',
      post_btn('Withdraw', 'withdraw', $j['id'], 'applied', 'ghost danger', 'Withdraw your application for ' . $j['title'] . '?'));
  endforeach; ?>

<?php else: ?>
  <form method="get" class="filter">
    <input type="hidden" name="tab" value="more">
    <select name="industry" onchange="this.form.submit()">
      <option value="">All industries</option>
      <?php foreach (INDUSTRIES() as $ind) echo '<option' . ($industry === $ind ? ' selected' : '') . '>' . e($ind) . '</option>'; ?>
    </select>
  </form>
  <?php if (!$more): ?>
    <div class="empty"><div class="empty-ic">🔍</div><h3>No more jobs here</h3><p>You've applied to every job in this list. Try another industry.</p></div>
  <?php endif; ?>
  <?php foreach ($more as $j):
    $skipped = ($u['swipes'][$j['id']] ?? '') === 'left';
    job_row($j,
      '<div class="pill ' . ($skipped ? 'skip' : 'mt') . '">' . ($skipped ? 'Skipped earlier' : match_score($j, $p) . '% match') . '</div>',
      '<p class="note">' . e($j['desc']) . '</p>',
      post_btn('Apply', 'apply', $j['id'], 'more'));
  endforeach; ?>
<?php endif; ?>

<?php app_foot('apply', count($invites));
