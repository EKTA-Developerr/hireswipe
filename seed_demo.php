<?php
/* DEMO DATA - adds 8 sample job seekers (with photos) so the employer swipe page and
   notifications have something to show.
     seed_demo.php           -> add demo candidates
     seed_demo.php?remove=1  -> remove them again
   Demo seeker login:  demo1@demo.local ... demo8@demo.local   /  password: demo123
   Demo employer login: employer@demo.local  /  password: demo123  (has jobs, applicants and interviews)
   DELETE THIS FILE (and the demo_assets folder) before going live. */
require 'config.php';

$people = [
  ['Aarav Mehta',  24, 'Ahmedabad',  'IT & Software',      "Bachelor's Degree", '1 - 3 years',          32000, ['Full-time', 'Remote']],
  ['Priya Sharma', 27, 'Surat',      'Marketing & Media',  "Bachelor's Degree", '3 - 5 years',          28000, ['Full-time', 'Freelance']],
  ['Rohan Desai',  30, 'Ahmedabad',  'Finance & Banking',  "Master's Degree",   '5 - 10 years',         42000, ['Full-time']],
  ['Neha Patel',   26, 'Vadodara',   'Education',          "Bachelor's Degree", '3 - 5 years',          24000, ['Full-time', 'Part-time']],
  ['Karan Joshi',  23, 'Rajkot',     'Marketing & Media',  '12th Pass',         'Less than 1 year',     18000, ['Freelance', 'Internship']],
  ['Sneha Iyer',   22, 'Ahmedabad',  'Healthcare',         "Bachelor's Degree", 'Fresher (no experience)', 20000, ['Full-time']],
  ['Vikram Singh', 34, 'Gandhinagar','Manufacturing',      'ITI / Diploma',     '5 - 10 years',         30000, ['Full-time', 'Contract']],
  ['Anjali Nair',  25, 'Surat',      'Customer Support',   '12th Pass',         '1 - 3 years',          21000, ['Part-time', 'Remote']],
];
$msg = '';

if (isset($_GET['remove'])) {
    $removed = 0;
    db_update(function (&$d) use (&$removed) {
        $ids = [];
        foreach ($d['users'] as $u) {
            if (substr($u['email'], -11) === '@demo.local') {
                $ids[] = (string)$u['id'];
                foreach (['picture', 'cv'] as $k) if (!empty($u['profile'][$k])) @unlink(upload_dir() . '/' . $u['profile'][$k]);
            }
        }
        $removed = count($ids);
        $d['users'] = array_values(array_filter($d['users'], fn($u) => !in_array((string)$u['id'], $ids, true)));
        $d['jobs'] = array_values(array_filter($d['jobs'] ?? [], fn($j) => !in_array((string)$j['employer_id'], $ids, true)));
        $d['interviews'] = array_values(array_filter($d['interviews'] ?? [], fn($iv) => !in_array((string)$iv['employer_id'], $ids, true) && !in_array((string)$iv['seeker_id'], $ids, true)));
        foreach ($d['users'] as &$u2) if (!empty($u2['applied'])) $u2['applied'] = array_values(array_filter($u2['applied'], fn($a) => strpos($a['job_id'], 'edemo') !== 0));
        unset($u2);
        foreach ($d['users'] as &$u) if (!empty($u['cand_swipes'])) foreach (array_keys($u['cand_swipes']) as $k) if (in_array((string)$k, $ids, true)) unset($u['cand_swipes'][$k]);
        unset($u);
    });
    $msg = "Removed $removed demo candidate(s).";
} else {
    $added = 0;
    db_update(function (&$d) use ($people, &$added) {
        foreach ($people as $i => [$name, $age, $city, $ind, $qual, $exp, $sal, $types]) {
            $email = 'demo' . ($i + 1) . '@demo.local';
            if (find_user($d, 'email', $email)) continue;
            $src = __DIR__ . '/demo_assets/avatar' . ($i + 1) . '.png';
            $pic = bin2hex(random_bytes(10)) . '.png';
            @copy($src, upload_dir() . '/' . $pic);
            $cv = bin2hex(random_bytes(10)) . '.pdf';
            file_put_contents(upload_dir() . '/' . $cv, "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
            $u = ['id' => count($d['users']) + 1 + time() + $i, 'name' => $name, 'phone' => '90000000' . sprintf('%02d', $i + 1), 'email' => $email,
                  'password' => password_hash('demo123', PASSWORD_DEFAULT), 'role' => 'work', 'profile_done' => true,
                  'profile' => ['name' => $name, 'age' => $age, 'location' => $city, 'nationality' => 'Indian', 'qualification' => $qual,
                                'experience' => $exp, 'salary' => $sal, 'emp_types' => $types, 'industries' => [$ind],
                                'picture' => $pic, 'cv' => $cv, 'cv_name' => str_replace(' ', '_', $name) . '_CV.pdf',
                                'updated' => time() - $i * 5400]];
            seed_invites($u);
            $d['users'][] = $u;
            $added++;
        }

        /* ---- a demo employer with 2 jobs, applicants, a shortlist and interviews ---- */
        if (!find_user($d, 'email', 'employer@demo.local')) {
            $eid = count($d['users']) + 1 + time() + 100;
            $seek = fn($n) => (int)find_user($d, 'email', "demo$n@demo.local")['id'];
            $d['users'][] = ['id' => $eid, 'name' => 'Ravi Patel', 'company' => 'Patel Traders', 'phone' => '9000000099', 'email' => 'employer@demo.local',
                'password' => password_hash('demo123', PASSWORD_DEFAULT), 'role' => 'hire',
                'cand_swipes' => [$seek(1) => ['d' => 'right', 'at' => time() - 7200], $seek(2) => ['d' => 'right', 'at' => time() - 6000],
                                  $seek(3) => ['d' => 'right', 'at' => time() - 5000], $seek(4) => ['d' => 'left', 'at' => time() - 4000]]];
            $d['jobs'][] = ['id' => 'edemo1', 'employer_id' => $eid, 'status' => 'open', 'created_at' => time() - 86400, 'title' => 'Sales Executive', 'company' => 'Patel Traders',
                'emp_type' => 'Full-time', 'industry' => 'Retail & Sales', 'workplace' => 'On-site', 'exp' => '1 - 3 years', 'min' => 18000, 'max' => 26000,
                'location' => 'Navrangpura, Ahmedabad, Gujarat', 'lat' => 23.0395, 'lng' => 72.5660, 'desc' => 'Visit shops, take orders and grow our local sales.', 'req' => ['Own bike', 'Good communication', '12th pass']];
            $d['jobs'][] = ['id' => 'edemo2', 'employer_id' => $eid, 'status' => 'open', 'created_at' => time() - 3600, 'title' => 'Accountant', 'company' => 'Patel Traders',
                'emp_type' => 'Full-time', 'industry' => 'Finance & Banking', 'workplace' => 'Hybrid', 'exp' => '3 - 5 years', 'min' => 28000, 'max' => 40000,
                'location' => 'Adajan, Surat, Gujarat', 'lat' => 21.1959, 'lng' => 72.7933, 'desc' => 'Handle books, GST returns and monthly reports.', 'req' => ['Tally', 'GST filing', 'B.Com']];
            foreach ([2 => 'edemo1', 3 => 'edemo1', 1 => 'edemo2'] as $n => $jid) {      // applicants
                $k = user_index($d, $seek($n));
                $d['users'][$k]['applied'][] = ['job_id' => $jid, 'source' => 'swipe', 'at' => time() - $n * 1800];
                $d['users'][$k]['swipes'][$jid] = 'right';
            }
            $mk = fn($n, $start, $dur, $title, $note) => ['id' => 'i' . bin2hex(random_bytes(4)), 'meeting_id' => new_meeting_id(), 'employer_id' => $eid, 'seeker_id' => $seek($n),
                'job_id' => null, 'title' => $title, 'company' => 'Patel Traders', 'start' => $start, 'duration' => $dur, 'notes' => $note, 'status' => 'scheduled', 'created_at' => time() - 7200];
            $now = time();
            $d['interviews'][] = $mk(3, strtotime('yesterday 11:00'), 30, 'Accountant', 'Bring your updated CV');
            $d['interviews'][] = $mk(2, strtotime('yesterday 16:30'), 45, 'Sales Executive', '');
            $d['interviews'][] = $mk(2, $now - 3 * 3600, 30, 'Sales Executive', 'Round 1');
            $d['interviews'][] = $mk(1, $now - 10 * 60, 60, 'Accountant', 'Please join on time');          // LIVE right now
            $d['interviews'][] = $mk(3, $now + 2 * 3600, 30, 'Accountant', 'Round 2');
            $d['interviews'][] = $mk(1, strtotime('tomorrow 10:30'), 45, 'Sales Executive', 'Keep your ID proof ready');
            $d['interviews'][] = $mk(2, strtotime('tomorrow 15:00'), 30, 'Sales Executive', '');
        }
    });
    $msg = "Added $added demo candidate(s).";
}
header_html('Demo Data');
echo '<div class="success">' . e($msg) . '</div>';
?>
<p style="text-align:center">Employer: sign up → choose <b>"looking for an employee"</b> → swipe candidates.<br>
   Employer demo: <b>employer@demo.local</b> / <b>demo123</b><br>
   Seeker demo: <b>demo1@demo.local</b> / <b>demo123</b></p>
<a href="random_profiles.php"><button type="button">Add random job profiles</button></a>
<a href="signup.php"><button type="button">Go to Sign Up</button></a>
<a href="seed_demo.php?remove=1"><button type="button" class="btn-red">Remove demo candidates</button></a>
<?php footer_html();
