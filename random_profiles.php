<?php
/* DEMO: adds RANDOM job-seeker profiles so the employer Home (swipe cards) has many candidates.
     random_profiles.php          -> add 12 random profiles
     random_profiles.php?n=30     -> add 30 (max 100)
   Login of any of them:  random<number>@demo.local / demo123
   They use the @demo.local domain, so  seed_demo.php?remove=1  removes them too.
   DELETE THIS FILE (and demo_assets/) before going live. */
require 'config.php';

$first = ['Aditya','Riya','Mohit','Pooja','Amit','Kavya','Sahil','Divya','Nikhil','Isha','Rahul','Meera','Arjun','Tanvi','Harsh','Simran','Yash','Komal','Deepak','Ritu','Manish','Swati','Varun','Nisha','Gaurav','Payal','Sanjay','Bhavna','Kunal','Jyoti'];
$last  = ['Sharma','Patel','Verma','Gupta','Shah','Mehta','Singh','Joshi','Desai','Nair','Iyer','Reddy','Khan','Das','Yadav','Pandey','Trivedi','Chauhan','Bhatt','Kapoor'];
$cities = ['Ahmedabad','Surat','Vadodara','Rajkot','Gandhinagar','Mumbai','Pune','Delhi','Jaipur','Indore','Bengaluru','Hyderabad','Lucknow','Kolkata','Chennai'];
$jobs   = ['IT & Software','Healthcare','Education','Finance & Banking','Retail & Sales','Manufacturing','Hospitality','Construction','Marketing & Media','Logistics','Customer Support'];

$n = max(1, min(100, (int)($_GET['n'] ?? 12)));
$added = 0;
db_update(function (&$d) use ($n, $first, $last, $cities, $jobs, &$added) {
    $start = 1;
    while (find_user($d, 'email', "random$start@demo.local")) $start++;
    for ($k = 0; $k < $n; $k++) {
        $i = $start + $k;
        $name  = $first[array_rand($first)] . ' ' . $last[array_rand($last)];
        $qual  = QUALIFICATIONS()[array_rand(QUALIFICATIONS())];
        $exp   = EXPERIENCES()[array_rand(EXPERIENCES())];
        $types = array_rand(array_flip(EMP_TYPES()), random_int(1, 3));
        $types = (array)$types;
        $inds  = (array)array_rand(array_flip($jobs), random_int(1, 2));
        do { $phone = '9' . random_int(100000000, 999999999); } while (find_user($d, 'phone', $phone));

        $pic = bin2hex(random_bytes(10)) . '.png';
        @copy(__DIR__ . '/demo_assets/avatar' . random_int(1, 8) . '.png', upload_dir() . '/' . $pic);
        $cv = bin2hex(random_bytes(10)) . '.pdf';
        file_put_contents(upload_dir() . '/' . $cv, "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

        $u = ['id' => count($d['users']) + 1 + time() + 1000 + $i, 'name' => $name, 'phone' => $phone, 'email' => "random$i@demo.local",
              'password' => password_hash('demo123', PASSWORD_DEFAULT), 'role' => 'work', 'profile_done' => true,
              'profile' => ['name' => $name, 'age' => random_int(19, 45), 'location' => $cities[array_rand($cities)], 'nationality' => 'Indian',
                            'qualification' => $qual, 'experience' => $exp, 'salary' => random_int(12, 60) * 1000,
                            'emp_types' => $types, 'industries' => $inds,
                            'picture' => $pic, 'cv' => $cv, 'cv_name' => str_replace(' ', '_', $name) . '_CV.pdf',
                            'updated' => time() - random_int(0, 86400)]];
        seed_invites($u);
        $d['users'][] = $u;
        $added++;
    }
});
header_html('Random Profiles');
echo '<div class="success">Added ' . (int)$added . ' random job-seeker profile(s).</div>';
?>
<p style="text-align:center">Open the employer <b>Home</b> tab to swipe them.<br>
   Employer demo: <b>employer@demo.local</b> / <b>demo123</b><br>
   Add more: <a href="random_profiles.php?n=30">random_profiles.php?n=30</a></p>
<a href="login.php"><button type="button">Go to Login</button></a>
<a href="seed_demo.php?remove=1"><button type="button" class="btn-red">Remove all demo data</button></a>
<?php footer_html();
