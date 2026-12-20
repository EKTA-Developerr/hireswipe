<?php
/* Job seeker: Apply tab = Invited | Applied | More jobs for you (client doc E1-E7) */
require 'config.php';
require_login();
$u = require_role('work');
$uid = $u['id'];
$tab = $_GET['tab'] ?? 'invites';
if (!in_array($tab, ['invites', 'applied', 'more'], true)) $tab = 'invites';

/* ---------- actions (POST then redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $act = $_POST['action'] ?? '';
    $msg = '';
    db_update(function (&$d) use ($uid, $act, &$msg) {
        $job = job_by_id($_POST['job_id'] ?? '', $d);
        if ($act === 'accept' || $act === 'decline') {
            $ok = invitation_respond($d, $uid, $_POST['inv_id'] ?? '', $act === 'accept');
            $msg = !$ok ? 'This invitation is no longer available.' : ($act === 'accept' ? 'Congratulations! Job accepted!' : 'Application rejected');
        } elseif ($act === 'apply' && $job && !$job['deleted'] && !$job['closed']) {
            seeker_apply($d, $uid, $job, 'more');
            $msg = 'Applied to ' . $job['title'];
        } elseif ($act === 'withdraw' && $job) {
            $a = app_index($d, $job['id'], $uid);
            if ($a !== null) { $d['applications'][$a]['applied'] = false; $d['applications'][$a]['seeker_interested'] = false; $d['applications'][$a]['updated_at'] = time(); }
            $ui = user_index($d, $uid); if ($ui !== null) unset($d['users'][$ui]['swipes'][$job['id']]);
            $msg = 'Application withdrawn';
        }
    });
    header('Location: apply.php?tab=' . urlencode($_POST['tab'] ?? $tab) . '&msg=' . urlencode($msg));
    exit;
}

$d = db_load();
$p = $u['profile'];
$msg = $_GET['msg'] ?? '';
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$industry = (string)($_GET['industry'] ?? '');

function hay_ok($j, $q) { return $q === '' || mb_stripos($j['title'] . ' ' . $j['company'] . ' ' . $j['location'] . ' ' . $j['industry'] . ' ' . $j['desc'], $q) !== false; }

/* every list is built the same way: [job, extra] rows, no job or invitation twice */
function list_rows($d, $u, $tab, $q, $industry) {
    $rows = []; $seen = [];
    $uid = $u['id'];
    if ($tab === 'invites') {
        foreach ($d['invitations'] ?? [] as $v) {
            if ((string)$v['seeker_id'] !== (string)$uid || $v['status'] !== 'pending' || isset($seen[$v['job_id']])) continue;
            $j = job_by_id($v['job_id'], $d);
            if (!$j || $j['deleted'] || $j['closed'] || !hay_ok($j, $q)) continue;
            $seen[$v['job_id']] = 1; $rows[] = [$j, $v];
        }
        usort($rows, fn($a, $b) => $b[1]['created_at'] <=> $a[1]['created_at']);
    } elseif ($tab === 'applied') {
        foreach ($d['applications'] ?? [] as $a) {
            if ((string)$a['seeker_id'] !== (string)$uid || isset($seen[$a['job_id']])) continue;
            // formally applied, or only swiped right (Interested) and not applied yet
            $interestedOnly = empty($a['applied']) && !empty($a['seeker_interested']) && (($u['swipes'][$a['job_id']] ?? '') === 'right');
            if (empty($a['applied']) && !$interestedOnly) continue;
            $j = job_by_id($a['job_id'], $d);
            if (!$j || $j['deleted'] || !hay_ok($j, $q)) continue;
            $seen[$a['job_id']] = 1; $rows[] = [$j, $a];
        }
        usort($rows, fn($a, $b) => ($b[1]['applied_at'] ?? $b[1]['created_at']) <=> ($a[1]['applied_at'] ?? $a[1]['created_at']));
    } else {
        foreach (all_jobs($d) as $j) {
            if (has_applied($d, $uid, $j['id']) || ($u['swipes'][$j['id']] ?? '') === 'left' || isset($seen[$j['id']])) continue;
            if (($industry !== '' && $j['industry'] !== $industry) || !hay_ok($j, $q)) continue;
            $seen[$j['id']] = 1; $rows[] = [$j, null];
        }
        usort($rows, fn($a, $b) => match_score($b[0], $u['profile']) <=> match_score($a[0], $u['profile']));
    }
    return $rows;
}
function job_row($j, $extraTop = '', $body = '', $buttons = '') {
    echo '<div class="row">';
    echo '<div class="row-ic" style="background:' . e($j['color']) . '">' . ($j['logo'] ? '<img src="' . e($j['logo']) . '" alt="" class="row-logo">' : $j['icon']) . '</div>';
    echo '<div class="row-main">' . $extraTop;
    echo '<h3>' . e($j['title']) . '</h3>';
    echo '<div class="jco">' . e($j['company']) . ', ' . e($j['location']) . '</div>';
    echo '<div class="jsal">' . e(salary_text($j)) . '</div>';
    echo $body . '</div>';
    if ($buttons) echo '<div class="row-btns">' . $buttons . '</div>';
    echo '</div>';
}
function post_btn($label, $action, $jobId, $tab, $cls = '', $confirm = '', $inv = '') {
    global $industry, $q;
    return '<form method="post"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>' . csrf_field()
         . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="job_id" value="' . e($jobId) . '"><input type="hidden" name="inv_id" value="' . e($inv) . '">'
         . '<input type="hidden" name="tab" value="' . e($tab) . '"><button class="btn sm ' . $cls . '">' . $label . '</button></form>';
}
function render_rows($rows, $tab, $u) {
    foreach ($rows as [$j, $x]) {
        if ($tab === 'invites') {
            job_row($j, '<div class="pill inv">Invited you · ' . e(date('d M', $x['created_at'])) . '</div>',
                '<div class="tags"><span>' . e($j['type']) . '</span><span>' . e($j['workplace']) . '</span></div>',
                post_btn('Accept', 'accept', $j['id'], 'invites', '', '', $x['id']) . post_btn('Decline', 'decline', $j['id'], 'invites', 'ghost', '', $x['id']));
        } elseif ($tab === 'applied' && empty($x['applied'])) {      // swiped right (Interested) but not applied yet
            job_row($j, '<div class="pill inv">Interested · ' . e(date('d M Y', $x['updated_at'] ?? $x['created_at'])) . '</div>', '<p class="note">You showed interest. Tap Apply so the company sees your application.</p>',
                post_btn('Apply', 'apply', $j['id'], 'applied'));
        } elseif ($tab === 'applied') {
            job_row($j, '<div class="pill ok">Applied · ' . e(date('d M Y', $x['applied_at'] ?? $x['created_at'])) . '</div>', '',
                post_btn('Withdraw', 'withdraw', $j['id'], 'applied', 'ghost danger', 'Withdraw your application for ' . $j['title'] . '?'));
        } else {
            job_row($j, '<div class="pill mt">' . match_score($j, $u['profile']) . '% match</div>', '<p class="note">' . e($j['desc']) . '</p>', post_btn('Apply', 'apply', $j['id'], 'more'));
        }
    }
}
function empty_html($tab, $searching) {
    if ($searching) return '<div class="empty"><div class="empty-ic">🔎</div><h3>No data found</h3><p>Try another word.</p></div>';
    $m = ['invites' => ['📭', 'No data found', 'When a company invites you to apply, it will show up here.', 'Keep swiping', 'home.php'],
          'applied' => ['🗂️', 'No data found', 'Jobs you apply to will appear here.', 'Find jobs', 'home.php'],
          'more'    => ['🔍', 'No data found', 'You have applied to or skipped every job right now.', 'Open Home', 'home.php']][$tab];
    return '<div class="empty"><div class="empty-ic">' . $m[0] . '</div><h3>' . $m[1] . '</h3><p>' . $m[2] . '</p><a class="btn" href="' . $m[4] . '">' . $m[3] . '</a></div>';
}

$rows = list_rows($d, $u, $tab, $q, $industry);
$slice = array_slice($rows, ($page - 1) * PAGE_SIZE, PAGE_SIZE);        // 10 at a time
$more = count($rows) > $page * PAGE_SIZE;

if (isset($_GET['partial'])) {                                           // used by the search box and "Load more"
    header('Content-Type: application/json');
    ob_start(); render_rows($slice, $tab, $u); $html = ob_get_clean();
    echo json_encode(['html' => $html, 'more' => $more, 'empty' => !$rows ? empty_html($tab, $q !== '') : '', 'count' => count($rows)]);
    exit;
}
$nInv = count(list_rows($d, $u, 'invites', '', ''));
$nApp = count(list_rows($d, $u, 'applied', '', ''));

app_head('Apply');
?>
<h1 class="page-title">Apply</h1>

<div class="tabs">
  <a href="apply.php?tab=invites" class="<?= $tab === 'invites' ? 'on' : '' ?>">Invited<?php if ($nInv): ?><b><?= $nInv ?></b><?php endif; ?></a>
  <a href="apply.php?tab=applied" class="<?= $tab === 'applied' ? 'on' : '' ?>">Applied<?php if ($nApp): ?><b><?= $nApp ?></b><?php endif; ?></a>
  <a href="apply.php?tab=more"    class="<?= $tab === 'more'    ? 'on' : '' ?>">More jobs for you</a>
</div>

<?php if ($msg): ?><div class="success"><?= e($msg) ?></div><?php endif; ?>

<div class="applysearch">
  <span class="sic">🔍</span><input type="search" id="aq" placeholder="Search jobs by keyword" value="<?= e($q) ?>" autocomplete="off">
</div>
<?php if ($tab === 'more'): ?>
  <form method="get" class="filter">
    <input type="hidden" name="tab" value="more">
    <select name="industry" id="aind" onchange="this.form.submit()">
      <option value="">All industries</option>
      <?php foreach (INDUSTRIES() as $ind) echo '<option' . ($industry === $ind ? ' selected' : '') . '>' . e($ind) . '</option>'; ?>
    </select>
  </form>
<?php endif; ?>

<div id="list"><?php if (!$rows) echo empty_html($tab, $q !== ''); else render_rows($slice, $tab, $u); ?></div>
<div class="center"><button type="button" class="btn ghost" id="moreBtn" style="<?= $more ? '' : 'display:none' ?>">Load more</button></div>

<script>
(function () {
  var tab = <?= json_encode($tab) ?>, ind = <?= json_encode($industry) ?>, page = <?= (int)$page ?>, timer = null;
  var list = document.getElementById('list'), btn = document.getElementById('moreBtn'), box = document.getElementById('aq');
  function load(reset) {
    if (reset) page = 1; else page++;
    var url = 'apply.php?partial=1&tab=' + encodeURIComponent(tab) + '&industry=' + encodeURIComponent(ind) + '&q=' + encodeURIComponent(box.value.trim()) + '&page=' + (reset ? 1 : page);
    fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (reset) list.innerHTML = r.empty || r.html; else list.insertAdjacentHTML('beforeend', r.html);
      btn.style.display = r.more ? '' : 'none';
    }).catch(function () { list.insertAdjacentHTML('beforeend', '<div class="error">Something went wrong please try again later.</div>'); });
  }
  box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { load(true); }, 400); });   // waits until typing stops
  btn.addEventListener('click', function () { load(false); });
})();
</script>
<?php app_foot('apply', $nInv);
