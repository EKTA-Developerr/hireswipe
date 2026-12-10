<?php
/* DEMO DATA: adds sample job seekers, employers (with logos and jobs), applications, invitations and one interview.
     seed_demo.php           -> add the demo data
     seed_demo.php?remove=1  -> remove it again
   Logins (password demo123):  employer@demo.local  employer2@demo.local  both@demo.local  demo1@demo.local ... demo8@demo.local
   DELETE THIS FILE (and demo_assets/) before going live. */
require 'config.php';
require __DIR__ . '/seed_lib.php';
$msg = '';
$demo = demo_dataset();
if (isset($_GET['remove'])) {
    $ids = array_column($demo['users'], 'id'); $jobIds = array_column($demo['jobs'], 'id');
    db_update(function (&$d) use ($ids, $jobIds) {
        foreach (['users' => 'id', 'jobs' => 'id', 'applications' => 'id', 'invitations' => 'id', 'interviews' => 'id', 'notifications' => 'id', 'subscriptions' => 'id'] as $t => $k) {
            $keep = array_column($GLOBALS["__demo"][$t], $k);
            $d[$t] = array_values(array_filter($d[$t] ?? [], fn($r) => !in_array($r[$k], $keep, true)));
        }
        $d['applications'] = array_values(array_filter($d['applications'], fn($a) => !in_array($a['job_id'], $jobIds, true)));
    });
    $msg = 'Demo data removed.';
} else {
    $GLOBALS['__demo'] = $demo;
    demo_copy_files();
    db_update(function (&$d) use ($demo) {
        foreach ($demo as $t => $rows) {
            $have = array_column($d[$t] ?? [], 'id');
            foreach ($rows as $r) if (!in_array($r['id'], $have, true) && !($t === 'users' && find_user($d, 'email', $r['email']))) $d[$t][] = $r;
        }
    });
    $msg = 'Demo data added.';
}
$GLOBALS['__demo'] = $demo;
header_html('Demo data');
echo '<div class="success">' . e($msg) . '</div><p style="font-size:14px">Employers: <b>employer@demo.local</b>, <b>employer2@demo.local</b><br>Both roles: <b>both@demo.local</b><br>Job seekers: <b>demo1@demo.local</b> … <b>demo8@demo.local</b><br>Password for all: <b>demo123</b></p>'
   . '<div class="links"><a href="login.php">Sign in</a><a href="seed_demo.php?remove=1">Remove demo data</a></div>';
footer_html();
