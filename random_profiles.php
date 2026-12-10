<?php
/* DEMO: adds random job seekers.  random_profiles.php (12)  |  random_profiles.php?n=30 (up to 100).  Login: random1@demo.local / demo123.
   Removed with seed_demo.php?remove=1 is NOT automatic: delete users with @random.local in phpMyAdmin if needed. DELETE THIS FILE before going live. */
require 'config.php';
require __DIR__ . '/seed_lib.php';
$n = max(1, min(100, (int)($_GET['n'] ?? 12)));
$first = ['Aditya', 'Bhavna', 'Chirag', 'Divya', 'Esha', 'Farhan', 'Gauri', 'Harsh', 'Isha', 'Jay', 'Kavya', 'Lakshmi', 'Manav', 'Nisha', 'Om', 'Pooja'];
$last = ['Shah', 'Patel', 'Mehta', 'Desai', 'Joshi', 'Trivedi', 'Parmar', 'Gandhi', 'Modi', 'Thakkar'];
$cities = ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot', 'Gandhinagar'];
demo_copy_files(); $F = demo_files(); $hash = password_hash('demo123', PASSWORD_DEFAULT);
$added = db_update(function (&$d) use ($n, $first, $last, $cities, $F, $hash) {
    $c = 0;
    for ($i = 1; $i <= $n; $i++) {
        $email = "random$i@random.local";
        if (find_user($d, 'email', $email)) continue;
        $nm = $first[array_rand($first)] . ' ' . $last[array_rand($last)]; $age = random_int(20, 45);
        $id = (int)(time() . random_int(100, 999)) + $i;
        $d['users'][] = ['id' => $id, 'name' => $nm, 'first_name' => explode(' ', $nm)[0], 'last_name' => explode(' ', $nm)[1], 'phone' => '97' . random_int(10000000, 99999999), 'email' => $email,
            'password' => $hash, 'sign_in' => 'password', 'created_at' => date('c'), 'role' => 'work', 'profile_done' => true,
            'profile' => ['name' => $nm, 'age' => $age, 'location' => $cities[array_rand($cities)] . ', Gujarat', 'lat' => null, 'lng' => null, 'nationality' => 'Indian', 'qualification' => QUALIFICATIONS()[array_rand(QUALIFICATIONS())],
                'tickets' => [['name' => 'First Aid', 'file' => null, 'file_name' => null]], 'experience' => random_int(0, max(0, $age - 20)), 'salary' => random_int(15, 50) * 1000,
                'emp_type' => SEEKER_EMP_TYPES()[array_rand(SEEKER_EMP_TYPES())], 'industries' => [INDUSTRY_LIST()[array_rand(INDUSTRY_LIST())]], 'picture' => $F['avatar' . random_int(1, 8)],
                'cv' => $F['cv'], 'cv_name' => 'CV.pdf', 'cv_size' => 1024, 'about' => '', 'work_type' => '', 'looking_for' => [], 'updated' => time()]];
        ensure_trial($d, $id);
        $c++;
    }
    return $c;
});
header_html('Random profiles');
echo '<div class="success">Added ' . (int)$added . ' random job seekers (random1@random.local ... / demo123).</div><div class="links"><a href="login.php">Sign in</a></div>';
footer_html();
