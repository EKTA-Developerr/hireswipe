<?php
/* Notification Center (client doc J2, J4): switches for each kind of notification, remembered per user */
require 'config.php';
require_login();
$u = current_user();
$role = user_role($u);
if (!$role) { header('Location: dashboard.php'); exit; }
$back = $role === 'hire' ? 'account.php' : 'profile.php';
$opts = NOTIF_OPTIONS();
$mine = [$role => $opts[$role], 'both' => $opts['both']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ajax = ($_POST['ajax'] ?? '') === '1';
    if (!csrf_ok()) { if ($ajax) { http_response_code(403); echo '{"ok":false}'; exit; } header('Location: notify_settings.php'); exit; }
    $uid = $u['id'];
    db_update(function (&$d) use ($uid, $mine) {
        $i = user_index($d, $uid);
        if ($ajax = ($_POST['ajax'] ?? '') === '1') {                       // one switch at a time
            if (($_POST['key'] ?? '') === 'push_all') { $d['users'][$i]['push_all'] = ($_POST['on'] ?? '') === '1'; return; }
            foreach ($mine as $grp => $list) if (isset($list[$_POST['key'] ?? ''])) $d['users'][$i]['notif_settings'][$grp][$_POST['key']] = ($_POST['on'] ?? '') === '1';
            return;
        }
        $d['users'][$i]['push_all'] = isset($_POST['push_all']);               // whole form saved with the button
        foreach ($mine as $grp => $list) foreach ($list as $k => $_) $d['users'][$i]['notif_settings'][$grp][$k] = isset($_POST['n'][$grp][$k]);
    });
    if ($ajax) { echo '{"ok":true}'; exit; }
    flash_set('Notification settings saved.');
    header('Location: notify_settings.php');
    exit;
}
$flash = flash_get();
app_head('Notification Center');
function sw($name, $label, $on, $attr = '') {
    echo '<label class="swrow"><span>' . e($label) . '</span><span class="sw"><input type="checkbox" name="' . e($name) . '"' . ($on ? ' checked' : '') . ' ' . $attr . '><i></i></span></label>';
}
?>
<a href="<?= $back ?>" class="back">‹ Profile</a>
<h1 class="page-title" style="margin-top:8px">Notification Center</h1>
<?php if ($flash): ?><div class="success"><?= e($flash) ?></div><?php endif; ?>
<form method="post" id="nform" class="formcard">
  <?= csrf_field() ?>
  <h3 class="swh">All push notifications</h3>
  <?php sw('push_all', 'Receive notifications', ($u['push_all'] ?? true) !== false, 'data-key="push_all"'); ?>
  <h3 class="swh"><?= $role === 'hire' ? 'Employer' : 'Job seeker' ?> notifications</h3>
  <?php foreach ($opts[$role] as $k => $label) sw("n[$role][$k]", $label, ($u['notif_settings'][$role][$k] ?? true) !== false, 'data-key="' . e($k) . '"'); ?>
  <h3 class="swh">For both</h3>
  <?php foreach ($opts['both'] as $k => $label) sw("n[both][$k]", $label, ($u['notif_settings']['both'][$k] ?? true) !== false, 'data-key="' . e($k) . '"'); ?>
  <button class="btn" style="margin-top:14px">Save</button>
</form>
<div class="toast" id="toast"></div>
<script>
var tok = <?= json_encode(csrf()) ?>, t;
document.querySelectorAll('#nform input[type=checkbox]').forEach(function (c) {
  c.addEventListener('change', function () {                       // each switch saves as soon as it is moved
    fetch('notify_settings.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ csrf: tok, ajax: '1', key: c.dataset.key, on: c.checked ? '1' : '0' }) })
      .then(function (r) { return r.json(); }).then(function (r) { toast(r.ok ? 'Saved' : 'Could not save'); }).catch(function () { toast('No connection'); });
  });
});
function toast(m) { var el = document.getElementById('toast'); el.textContent = m; el.classList.add('on'); clearTimeout(t); t = setTimeout(function () { el.classList.remove('on'); }, 1400); }
</script>
<?php app_foot($role === 'hire' ? 'account' : 'profile', 0, $role === 'hire' ? 'hire' : 'work');
