<?php
/* Employer: Search tab = People | Job | Invited | Applied (client doc H1-H8) */
require 'config.php';
require_login();
$u = require_role('hire');
$uid = $u['id'];
$tab = $_GET['tab'] ?? 'people';
if (!in_array($tab, ['people', 'job', 'invited', 'applied'], true)) $tab = 'people';

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $act = $_POST['action'] ?? '';
    $msg = '';
    db_update(function (&$d) use ($uid, $act, &$msg) {
        if ($act === 'invite') {
            $r = invite_candidate($d, $uid, (string)($_POST['sid'] ?? ''), (string)($_POST['job_id'] ?? ''));
            $msg = ['ok' => 'Invitation sent.', 'dup' => 'You already invited this person to this job.', 'applied' => 'This person already applied to that job.', 'bad' => 'Choose one of your open jobs first.'][$r];
        } elseif ($act === 'interest') {
            $msg = employer_show_interest($d, $uid, (string)($_POST['sid'] ?? ''), (string)($_POST['job_id'] ?? '')) ? 'Interest sent. An interview was created for both of you.' : 'Could not save. Please try again.';
        }
    });
    header('Location: search.php?tab=' . urlencode($_POST['tab'] ?? $tab) . '&msg=' . urlencode($msg));
    exit;
}

$d = db_load();
$q = trim((string)($_GET['q'] ?? ''));
$fInd = (string)($_GET['ind'] ?? '');
$fExp = (string)($_GET['exp'] ?? '');
$fLoc = trim((string)($_GET['loc'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$myJobs = array_values(array_filter(employer_jobs($d, $uid), fn($j) => ($j['status'] ?? 'open') === 'open'));
$msg = $_GET['msg'] ?? '';

function s_rows($d, $u, $tab, $q, $fInd, $fExp, $fLoc) {
    $uid = $u['id']; $rows = [];
    if ($tab === 'people') {
        foreach (candidates_for($d, $u) as $x) {
            $p = $x['profile'];
            if ($q !== '' && mb_stripos($x['name'], $q) === false) continue;
            if ($fInd !== '' && !in_array($fInd, $p['industries'] ?? [], true)) continue;
            if ($fExp !== '' && ctype_digit($fExp) && (int)($p['experience'] ?? 0) < (int)$fExp) continue;
            if ($fLoc !== '' && mb_stripos($p['location'] ?? '', $fLoc) === false) continue;
            $rows[] = $x;
        }
        usort($rows, fn($a, $b) => (int)($b['profile']['updated'] ?? 0) <=> (int)($a['profile']['updated'] ?? 0));
    } elseif ($tab === 'job') {
        foreach (array_reverse(employer_jobs($d, $uid)) as $j) if ($q === '' || mb_stripos($j['title'], $q) !== false) $rows[] = $j;
    } elseif ($tab === 'invited') {
        foreach (array_reverse($d['invitations'] ?? []) as $v) {
            if ((string)$v['employer_id'] !== (string)$uid) continue;
            $x = find_user($d, 'id', $v['seeker_id']); $j = job_by_id($v['job_id'], $d);
            if (!$x || !$j || $j['deleted'] || ($q !== '' && mb_stripos($x['name'], $q) === false)) continue;
            $rows[] = [$x, $j, $v];
        }
    } else {
        foreach ($d['jobs'] ?? [] as $pj) {
            if ((string)$pj['employer_id'] !== (string)$uid || !empty($pj['deleted'])) continue;
            foreach (job_applicants($d, $pj['id']) as [$x, $at, $a]) {
                if ($q !== '' && mb_stripos($x['name'], $q) === false) continue;
                $rows[] = [$x, job_from_post($pj, $d), $a, $at];
            }
        }
        usort($rows, fn($a, $b) => $b[3] <=> $a[3]);
    }
    return $rows;
}
function s_person($x, $sub = '') {
    $p = $x['profile']; $src = pic_src($x);
    echo $src ? '<img class="row-pic" src="' . e($src) . '" alt="">' : '<div class="row-pic ph">' . e(initials_of($x['name'])) . '</div>';
    echo '<div class="row-main"><h3><a href="candidate.php?id=' . (int)$x['id'] . '">' . e($x['name']) . '</a>' . (!empty($p['age']) ? ', ' . (int)$p['age'] : '') . '</h3>';
    echo '<div class="jco">📍 ' . e($p['location'] ?? '') . ' · ' . e(exp_text($p['experience'] ?? '')) . '</div>' . $sub;
}
function s_render($rows, $tab, $d, $uid, $myJobs) {
    foreach ($rows as $r) {
        echo '<div class="row">';
        if ($tab === 'people') {
            $x = $r; $p = $x['profile'];
            $free = array_values(array_filter($myJobs, fn($j) => invitation_for($d, $j['id'], $x['id']) === null && !has_applied($d, $x['id'], $j['id'])));
            s_person($x, '<div class="jsal">' . e(money($p['salary'] ?? 0)) . ' / month expected</div><div class="tags">' . implode('', array_map(fn($i) => '<span>🏢 ' . e($i) . '</span>', array_slice($p['industries'] ?? [], 0, 3))) . '</div>');
            echo '</div><div class="row-btns">';
            if (!$myJobs) echo '<a class="btn sm ghost" href="postjob.php">Post a job first</a>';
            elseif (!$free) echo '<span class="pill ok">Invited ✓</span>';
            else {
                echo '<form method="post" class="invform">' . csrf_field() . '<input type="hidden" name="action" value="invite"><input type="hidden" name="tab" value="people"><input type="hidden" name="sid" value="' . (int)$x['id'] . '">';
                echo '<select name="job_id" aria-label="Job">';
                foreach ($free as $j) echo '<option value="' . e($j['id']) . '">' . e($j['title']) . '</option>';
                echo '</select><button class="btn sm">Invite</button></form>';
            }
            echo '</div>';
        } elseif ($tab === 'job') {
            $j = $r; $jv = job_from_post($j, $d); $open = ($j['status'] ?? 'open') === 'open';
            echo '<div class="row-ic" style="background:' . e($jv['color']) . '">' . ($jv['logo'] ? '<img src="' . e($jv['logo']) . '" alt="" class="row-logo">' : $jv['icon']) . '</div>';
            echo '<div class="row-main"><h3>' . e($j['title']) . ' <span class="pill ' . ($open ? 'ok' : 'off') . '">' . ($open ? 'Open' : 'Closed') . '</span></h3>';
            echo '<div class="jco">' . e($j['location']) . '</div><div class="jsal">' . e(salary_text($jv)) . '</div></div><div class="row-btns">';
            echo '<a class="btn sm ghost" href="postjob.php?edit=' . e($j['id']) . '">Edit</a>';
            echo '<form method="post" action="postjob.php" onsubmit="return confirm(\'Are you sure you want to delete this job?\')">' . csrf_field() . '<input type="hidden" name="action" value="delete"><input type="hidden" name="back" value="search"><input type="hidden" name="job_id" value="' . e($j['id']) . '"><button class="btn sm ghost danger">Delete</button></form></div>';
        } elseif ($tab === 'invited') {
            [$x, $j, $v] = $r;
            $cls = ['pending' => 'inv', 'accepted' => 'ok', 'declined' => 'off'][$v['status']] ?? 'inv';
            s_person($x, '<div class="jco">For ' . e($j['title']) . '</div><div class="muted sm">Invited ' . e(lcfirst(time_ago($v['created_at']))) . '</div>');
            echo '</div><div class="row-btns"><span class="pill ' . $cls . '">' . ucfirst(e($v['status'])) . '</span></div>';
        } else {
            [$x, $j, $a, $at] = $r;
            s_person($x, '<div class="jco">Applied for ' . e($j['title']) . '</div><div class="muted sm">' . e(lcfirst(time_ago($at))) . '</div>');
            echo '</div><div class="row-btns">';
            $wait = null;                                   // an interview that still needs a date and time
            foreach ($d['interviews'] ?? [] as $iv)
                if ((string)$iv['employer_id'] === (string)$uid && (string)$iv['seeker_id'] === (string)$x['id'] && ($iv['job_id'] ?? null) === $j['id'] && !empty($iv['unscheduled']) && ($iv['status'] ?? '') !== 'cancelled') $wait = $iv;
            if ($wait) echo '<a class="btn sm" href="interview_new.php?iid=' . e($wait['id']) . '">📅 Schedule interview</a>';
            elseif (!empty($a['employer_interested'])) echo '<a class="btn sm" href="interview.php">🎥 Interview ready</a>';
            else echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="interest"><input type="hidden" name="tab" value="applied"><input type="hidden" name="sid" value="' . (int)$x['id'] . '"><input type="hidden" name="job_id" value="' . e($j['id']) . '"><button class="btn sm">✓ Interested</button></form>';
            echo '</div>';
        }
        echo '</div>';
    }
}
function s_empty($tab, $searching) {
    $t = ['people' => 'No people found', 'job' => 'No jobs posted yet', 'invited' => 'No invitations sent yet', 'applied' => 'No applicants yet'][$tab];
    $m = $searching ? 'Try a different search.' : ['people' => 'Job seekers appear here once they finish their profile.', 'job' => 'Post your first job from the Post Job tab.', 'invited' => 'Invite people from the People tab.', 'applied' => 'People who apply to your jobs appear here.'][$tab];
    return '<div class="empty"><div class="empty-ic">🔎</div><h3>No data found</h3><p>' . e($t . '. ' . $m) . '</p></div>';
}

$rows = s_rows($d, $u, $tab, $q, $fInd, $fExp, $fLoc);
$slice = array_slice($rows, ($page - 1) * PAGE_SIZE, PAGE_SIZE);
$more = count($rows) > $page * PAGE_SIZE;
if (isset($_GET['partial'])) {
    header('Content-Type: application/json');
    ob_start(); s_render($slice, $tab, $d, $uid, $myJobs); $html = ob_get_clean();
    echo json_encode(['html' => $html, 'more' => $more, 'empty' => $rows ? '' : s_empty($tab, $q !== '' || $fInd !== '' || $fExp !== '' || $fLoc !== '')]);
    exit;
}

app_head('Search');
?>
<a href="hire.php" class="back">‹ Home</a>
<h1 class="page-title" style="margin-top:8px">Search</h1>
<div class="tabs t4">
  <?php foreach (['people' => 'People', 'job' => 'Job', 'invited' => 'Invited', 'applied' => 'Applied'] as $k => $l): ?>
    <a href="search.php?tab=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>
<?php if ($msg): ?><div class="success"><?= e($msg) ?></div><?php endif; ?>
<div class="applysearch"><span class="sic">🔍</span><input type="search" id="sq" placeholder="<?= $tab === 'job' ? 'Search by job title' : 'Search by name' ?>" value="<?= e($q) ?>" autocomplete="off"></div>
<?php if ($tab === 'people'): ?>
<div class="filter filters3">
  <select id="sind"><option value="">All industries</option><?php foreach (INDUSTRIES() as $i) echo '<option' . ($fInd === $i ? ' selected' : '') . '>' . e($i) . '</option>'; ?></select>
  <select id="sexp"><option value="">Any experience</option><?php foreach ([1, 2, 3, 5, 10] as $n) echo '<option value="' . $n . '"' . ($fExp === (string)$n ? ' selected' : '') . '>' . $n . '+ years</option>'; ?></select>
  <input type="text" id="sloc" placeholder="📍 Location" value="<?= e($fLoc) ?>">
</div>
<?php endif; ?>
<div id="list"><?php if (!$rows) echo s_empty($tab, $q !== ''); else s_render($slice, $tab, $d, $uid, $myJobs); ?></div>
<div class="center"><button type="button" class="btn ghost" id="moreBtn" style="<?= $more ? '' : 'display:none' ?>">Load more</button></div>
<script>
(function () {
  var tab = <?= json_encode($tab) ?>, page = 1, timer = null;
  var list = document.getElementById('list'), btn = document.getElementById('moreBtn'), box = document.getElementById('sq');
  var ind = document.getElementById('sind'), exp = document.getElementById('sexp'), loc = document.getElementById('sloc');
  function load(reset) {
    page = reset ? 1 : page + 1;
    var url = 'search.php?partial=1&tab=' + tab + '&q=' + encodeURIComponent(box.value.trim()) + '&page=' + page
      + (ind ? '&ind=' + encodeURIComponent(ind.value) + '&exp=' + exp.value + '&loc=' + encodeURIComponent(loc.value.trim()) : '');
    fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (reset) list.innerHTML = r.empty || r.html; else list.insertAdjacentHTML('beforeend', r.html);
      btn.style.display = r.more ? '' : 'none';
    }).catch(function () { list.insertAdjacentHTML('beforeend', '<div class="error">Something went wrong please try again later.</div>'); });
  }
  function soon() { clearTimeout(timer); timer = setTimeout(function () { load(true); }, 400); }   // waits until typing stops
  [box, loc].forEach(function (el) { if (el) el.addEventListener('input', soon); });
  [ind, exp].forEach(function (el) { if (el) el.addEventListener('change', soon); });
  btn.addEventListener('click', function () { load(false); });
})();
</script>
<?php app_foot('hire', 0, 'hire');
