<?php
/* Switch user (client doc K5): toggle between the employer and job seeker profile of one account */
require 'config.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) { header('Location: dashboard.php'); exit; }
$u = current_user();
$target = user_role($u) === 'hire' ? 'work' : 'hire';
$uid = $u['id'];
db_update(function (&$d) use ($uid, $target) { $i = user_index($d, $uid); if ($i !== null) $d['users'][$i]['role'] = $target; });
if ($target === 'hire' && !has_hire($u)) { flash_set('Please create employer'); header('Location: employer_setup.php'); exit; }
if ($target === 'work' && !has_work($u)) { flash_set('Please create employee'); header('Location: setup.php'); exit; }
header('Location: ' . home_for($target));
