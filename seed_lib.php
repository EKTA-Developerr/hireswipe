<?php
/* Sample data for testing (used by seed_demo.php and tools/make_sample_sql.php).
   Logins: employer@demo.local / employer2@demo.local / both@demo.local / demo1@demo.local ... demo8@demo.local   password: demo123 */
function demo_files() {          // fixed names so the SQL file and the uploads folder always agree
    $o = [];
    for ($i = 1; $i <= 8; $i++) $o["avatar$i"] = sprintf('de%018d.png', $i);          // job seeker pictures
    for ($i = 1; $i <= 3; $i++) $o["logo$i"] = sprintf('df%018d.png', $i);            // company logos
    $o['cv'] = 'dc000000000000000001.pdf';
    return $o;
}
function demo_dataset() {
    $now = time(); $F = demo_files(); $hash = password_hash('demo123', PASSWORD_DEFAULT);
    $ind = INDUSTRY_LIST();
    $users = []; $jobs = []; $apps = []; $invs = []; $ivs = []; $subs = []; $notes = [];
    $people = [  // name, age, location, [lat,lng], industry, qualification, experience(yrs), salary, emp_type, tickets
      ['Aarav Mehta', 24, 'Ahmedabad', [23.0225, 72.5714], 'Information & Communication Technology', "Bachelor's Degree", 2, 32000, 'Full time', ['Working with Children Check', 'First Aid']],
      ['Priya Sharma', 27, 'Surat', [21.1702, 72.8311], 'Marketing & Communications', "Bachelor's Degree", 4, 28000, 'Full time', ['Google Ads Certificate']],
      ['Rohan Desai', 30, 'Ahmedabad', [23.0300, 72.5800], 'Insurance & Superannuation', "Master's Degree", 7, 42000, 'Full time', ['Insurance Licence']],
      ['Neha Patel', 26, 'Vadodara', [22.3072, 73.1812], 'Education & Training', "Bachelor's Degree", 3, 24000, 'Half time', ['B.Ed Certificate']],
      ['Karan Joshi', 23, 'Rajkot', [22.3039, 70.8022], 'Sales', '12th Pass', 1, 18000, 'Casual', ['Forklift Licence']],
      ['Sneha Iyer', 22, 'Ahmedabad', [23.0400, 72.5600], 'Healthcare & Medical', "Bachelor's Degree", 0, 20000, 'Full time', ['CPR Certificate']],
      ['Vikram Singh', 34, 'Gandhinagar', [23.2156, 72.6369], 'Manufacturing', 'ITI / Diploma', 9, 30000, 'Full time', ['Safety Card', 'Crane Licence']],
      ['Anjali Nair', 25, 'Surat', [21.1800, 72.8200], 'Retail & Consumer Products', '12th Pass', 2, 21000, 'Half time', ['Cash Handling Certificate']],
    ];
    foreach ($people as $i => [$nm, $age, $loc, $ll, $in, $q, $exp, $sal, $et, $tk]) {
        $id = 9100001 + $i; $n = $i + 1; [$f, $l] = explode(' ', $nm);
        $users[] = ['id' => $id, 'name' => $nm, 'first_name' => $f, 'last_name' => $l, 'phone' => '98000000' . sprintf('%02d', $n), 'email' => "demo$n@demo.local", 'password' => $hash, 'sign_in' => 'password',
            'created_at' => date('c', $now - $n * 3600), 'role' => 'work', 'profile_done' => true,
            'profile' => ['name' => $nm, 'age' => $age, 'location' => $loc . ', Gujarat', 'lat' => $ll[0], 'lng' => $ll[1], 'nationality' => 'Indian', 'qualification' => $q,
                'tickets' => array_map(fn($t) => ['name' => $t, 'file' => null, 'file_name' => null], $tk), 'experience' => $exp, 'salary' => $sal, 'emp_type' => $et,
                'industries' => [$in], 'picture' => $F["avatar$n"], 'cv' => $F['cv'], 'cv_name' => str_replace(' ', '_', $nm) . '_CV.pdf', 'cv_size' => 1024,
                'about' => '', 'work_type' => $i % 3 ? 'Hybrid' : 'On-site', 'looking_for' => ['Flexible hours', 'Growth opportunities'], 'updated' => $now - $n * 600]];
        $subs[] = ['id' => 'sd' . $n, 'user_id' => $id, 'plan' => 'trial', 'start' => $now, 'end' => $now + 14 * 86400];
    }
    $emps = [
      [9200001, 'employer@demo.local', 'Rita Kapoor', '9811100001', 'BrightPath Tech', 'Ahmedabad, Gujarat', [23.0225, 72.5714], 'Information & Communication Technology', 'HR Manager', 'Full time', 32000, 'We hire developers and testers for our product team.', 'logo1'],
      [9200002, 'employer2@demo.local', 'Dr. Mehul Shah', '9811100002', 'NovaCare Clinics', 'Vadodara, Gujarat', [22.3072, 73.1812], 'Healthcare & Medical', 'Operations Head', 'Full time', 28000, 'We hire nurses and front-desk staff for our clinics.', 'logo2'],
    ];
    foreach ($emps as [$id, $em, $nm, $ph, $co, $loc, $ll, $in, $pos, $et, $sal, $det, $logo]) {
        $users[] = ['id' => $id, 'name' => $nm, 'first_name' => explode(' ', $nm)[0], 'last_name' => '', 'phone' => $ph, 'email' => $em, 'password' => $hash, 'sign_in' => 'password',
            'created_at' => date('c', $now - 86400), 'role' => 'hire', 'employer_done' => true,
            'employer' => ['company' => $co, 'location' => $loc, 'lat' => $ll[0], 'lng' => $ll[1], 'industry' => $in, 'position' => $pos, 'emp_type' => $et, 'salary' => $sal, 'detail' => $det,
                           'logo' => $F[$logo], 'contact' => $ph, 'company_email' => $em, 'updated' => $now - 86400]];
        $subs[] = ['id' => 'se' . $id, 'user_id' => $id, 'plan' => 'trial', 'start' => $now, 'end' => $now + 14 * 86400];
    }
    // one person who has BOTH profiles under one account (Switch user demo)
    $users[] = ['id' => 9300001, 'name' => 'Both Demo', 'first_name' => 'Both', 'last_name' => 'Demo', 'phone' => '9822200001', 'email' => 'both@demo.local', 'password' => $hash, 'sign_in' => 'password',
        'created_at' => date('c', $now - 7200), 'role' => 'hire', 'profile_done' => true, 'employer_done' => true,
        'profile' => ['name' => 'Both Demo', 'age' => 29, 'location' => 'Ahmedabad, Gujarat', 'lat' => 23.0225, 'lng' => 72.5714, 'nationality' => 'Indian', 'qualification' => "Bachelor's Degree",
            'tickets' => [['name' => 'White Card', 'file' => null, 'file_name' => null]], 'experience' => 5, 'salary' => 35000, 'emp_type' => 'Full time', 'industries' => ['Consulting & Strategy'],
            'picture' => $F['avatar4'], 'cv' => $F['cv'], 'cv_name' => 'Both_Demo_CV.pdf', 'cv_size' => 1024, 'about' => '', 'work_type' => 'Remote', 'looking_for' => [], 'updated' => $now - 3000],
        'employer' => ['company' => 'Both Demo Consulting', 'location' => 'Ahmedabad, Gujarat', 'lat' => 23.0225, 'lng' => 72.5714, 'industry' => 'Consulting & Strategy', 'position' => 'Founder',
                       'emp_type' => 'Part time', 'salary' => 25000, 'detail' => 'We hire part-time analysts.', 'logo' => $F['logo3'], 'contact' => '9822200001', 'company_email' => 'both@demo.local', 'updated' => $now - 3000]];
    $subs[] = ['id' => 'sb1', 'user_id' => 9300001, 'plan' => 'trial', 'start' => $now, 'end' => $now + 14 * 86400];

    $J = [ // id, employer, title, emp_type, job_type, workplace, exp, salary, location, [lat,lng], desc, req
      ['jd1', 9200001, 'Junior Web Developer', 'Full time', 'Full time', 'On-site', 1, 30000, 'Navrangpura, Ahmedabad', [23.0395, 72.5600], 'Build and maintain responsive websites with a friendly product team.', ['HTML, CSS and JavaScript', 'Basic PHP', 'Good communication']],
      ['jd2', 9200001, 'Mobile App Tester', 'Full time', 'Contract', 'Remote', 0, 22000, 'Ahmedabad, Gujarat', [23.0225, 72.5714], 'Test Android and iOS apps, report bugs and verify fixes before every release.', ['Attention to detail', 'Own smartphone']],
      ['jd3', 9200001, 'Data Entry Analyst', 'Part time', 'Casual', 'Hybrid', 0, 16000, 'Satellite, Ahmedabad', [23.0300, 72.5200], 'Clean and update product data in spreadsheets and our admin dashboard.', ['Fast typing', 'Excel / Sheets']],
      ['jd4', 9200002, 'Staff Nurse', 'Full time', 'Full time', 'On-site', 2, 28000, 'Alkapuri, Vadodara', [22.3100, 73.1700], 'Patient care, vitals monitoring and support for doctors in a 40-bed clinic.', ['Nursing diploma', 'Valid registration']],
      ['jd5', 9200002, 'Clinic Receptionist', 'Part time', 'Part time', 'On-site', 1, 18000, 'Alkapuri, Vadodara', [22.3100, 73.1700], 'Greet patients, manage appointments and keep records up to date.', ['Good communication', 'Basic computer skills']],
      ['jd6', 9300001, 'Business Analyst Intern', 'Internship', 'Internship', 'Hybrid', 0, 12000, 'Ahmedabad, Gujarat', [23.0225, 72.5714], 'Support our consulting team with research and reports.', []],
    ];
    foreach ($J as $k => [$id, $e, $t, $et, $jt, $wp, $exp, $sal, $loc, $ll, $desc, $req]) {
        $co = array_values(array_filter($users, fn($u) => $u['id'] === $e))[0]['employer'];
        $jobs[] = ['id' => $id, 'employer_id' => $e, 'title' => $t, 'company' => $co['company'], 'emp_type' => $et, 'job_type' => $jt, 'workplace' => $wp, 'exp_years' => $exp, 'salary' => $sal,
                   'location' => $loc, 'lat' => $ll[0], 'lng' => $ll[1], 'desc' => $desc, 'req' => $req, 'industry' => $co['industry'], 'status' => 'open', 'deleted' => false, 'created_at' => $now - 86400 + $k * 60];
    }
    $app = function ($j, $s, $applied, $si, $ei, $at) use (&$apps, $jobs) {
        $emp = array_values(array_filter($jobs, fn($x) => $x['id'] === $j))[0]['employer_id'];
        $apps[] = ['id' => "ap_$j" . "_$s", 'job_id' => $j, 'employer_id' => $emp, 'seeker_id' => $s, 'applied' => $applied, 'seeker_interested' => $si, 'employer_interested' => $ei, 'video_link' => null,
                   'created_at' => $at, 'updated_at' => $at, 'applied_at' => $applied ? $at : null];
    };
    $app('jd1', 9100001, true, true, true, $now - 5000);      // a match: interview created below
    $app('jd1', 9100002, true, true, true, $now - 4000);      // applied and shortlisted: interview already scheduled below
    $app('jd2', 9100003, false, true, false, $now - 3000);    // only interested
    $app('jd4', 9100006, true, true, false, $now - 2000);
    $mid = 'k7m-4xqd-p9r';
    $ivs[] = ['id' => 'ivd1', 'meeting_id' => $mid, 'employer_id' => 9200001, 'seeker_id' => 9100001, 'job_id' => 'jd1', 'title' => 'Junior Web Developer', 'company' => 'BrightPath Tech',
              'start' => $now - 4800, 'duration' => 0, 'notes' => '', 'status' => 'scheduled', 'auto' => true, 'unscheduled' => true, 'via' => 'match', 'created_at' => $now - 4800];   // matched: waits for the employer to pick a time
    $apps[0]['video_link'] = meeting_link($mid);
    $mid2 = 'p2r-9m3k-w5x';
    $ivs[] = ['id' => 'ivd2', 'meeting_id' => $mid2, 'employer_id' => 9200001, 'seeker_id' => 9100002, 'job_id' => 'jd1', 'title' => 'Junior Web Developer', 'company' => 'BrightPath Tech',
              'start' => $now + 3600, 'duration' => 30, 'notes' => 'Please keep your CV ready', 'status' => 'scheduled', 'scheduled_at' => $now - 600, 'via' => 'match', 'created_at' => $now - 3000];
    $apps[1]['video_link'] = meeting_link($mid2);
    $invs[] = ['id' => 'vd1', 'employer_id' => 9200001, 'seeker_id' => 9100004, 'job_id' => 'jd3', 'status' => 'pending', 'created_at' => $now - 3600, 'updated_at' => $now - 3600];
    $invs[] = ['id' => 'vd2', 'employer_id' => 9200002, 'seeker_id' => 9100005, 'job_id' => 'jd5', 'status' => 'pending', 'created_at' => $now - 1800, 'updated_at' => $now - 1800];
    $n = function ($uid, $role, $type, $t, $m, $at) use (&$notes) { $notes[] = ['id' => 'nd' . count($notes), 'user_id' => $uid, 'role' => $role, 'type' => $type, 'title' => $t, 'message' => $m,
        'img' => ['type' => 'initial', 'text' => $t], 'read' => false, 'at' => $at, 'key' => null]; };
    $n(9100001, 'work', 'match', "It's a match with BrightPath Tech", 'Junior Web Developer · Your video interview link is ready in the Interview tab.', $now - 4800);
    $n(9200001, 'hire', 'match', "It's a match with Aarav Mehta", 'Junior Web Developer · Your video interview link is ready in the Interview tab.', $now - 4800);
    $n(9200001, 'hire', 'applied', 'Priya Sharma applied for Junior Web Developer', '4 years · Surat · expects ₹28,000/month', $now - 4000);
    $n(9100004, 'work', 'invitation', 'BrightPath Tech invited you to apply', 'Data Entry Analyst · Satellite, Ahmedabad · ₹16,000 / month', $now - 3600);
    $n(9100005, 'work', 'invitation', 'NovaCare Clinics invited you to apply', 'Clinic Receptionist · Alkapuri, Vadodara · ₹18,000 / month', $now - 1800);
    return ['users' => $users, 'jobs' => $jobs, 'applications' => $apps, 'invitations' => $invs, 'interviews' => $ivs, 'notifications' => $notes, 'subscriptions' => $subs, 'otps' => [], 'resets' => []];
}
/* copy the sample pictures / logos / CV into uploads/ under their fixed names */
function demo_copy_files() {
    $dir = upload_dir();
    foreach (demo_files() as $key => $name) {
        $src = __DIR__ . '/demo_assets/' . (strpos($key, 'avatar') === 0 ? $key . '.png' : (strpos($key, 'logo') === 0 ? $key . '.png' : 'sample_cv.pdf'));
        if (is_file($src) && !is_file("$dir/$name")) @copy($src, "$dir/$name");
    }
}
