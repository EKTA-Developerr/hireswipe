<?php
/* =====================================================================
   PROFILE VALIDATION + SAVING  (used by the setup wizards and by Edit profile)
   Messages follow the client document, section 10: "Enter a valid <field>."
   ===================================================================== */
function v_plain($s, $label) {                                   // plain text, 1 to 255 characters
    $s = trim((string)$s);
    $len = preg_match_all('/./us', $s);
    if ($s === '' || $len > 255 || !preg_match("/^[\p{L}\p{N} .,_&'’()\/#+@:-]+$/u", $s)) return "Enter a valid $label.";
    return '';
}
function v_whole($s) { return preg_match('/^\d{1,9}$/', trim((string)$s)); }
function v_latlng($lat, $lng) {                                  // returns [lat, lng] (null when no pin) or false when invalid
    if ($lat === '' && $lng === '') return [null, null];
    if (!is_numeric($lat) || !is_numeric($lng) || abs($lat) > 90 || abs($lng) > 180) return false;
    return [round((float)$lat, 6), round((float)$lng, 6)];
}

/* ---------------- job seeker ---------------- */
/* $in = $_POST, $files = $_FILES, $old = current profile (or []). Returns [errors, profile, newFiles]. Uploaded files are saved; the caller removes them if there are errors. */
function seeker_process($in, $files, $old, $extras = false) {
    $err = []; $new = [];
    $p = [];
    $p['name'] = trim($in['name'] ?? '');
    if ($m = v_plain($p['name'], 'name')) $err['name'] = $m;
    $age = trim($in['age'] ?? '');
    if (!v_whole($age) || (int)$age < 14 || (int)$age > 90) $err['age'] = 'Enter a valid age.'; else $p['age'] = (int)$age;
    $p['location'] = trim($in['location'] ?? '');
    if (preg_match_all('/./us', $p['location']) < 2 || preg_match_all('/./us', $p['location']) > 255) $err['location'] = 'Enter a valid location.';
    $ll = v_latlng(trim($in['lat'] ?? ''), trim($in['lng'] ?? ''));
    if ($ll === false) $err['location'] = 'Enter a valid location.'; else { $p['lat'] = $ll[0]; $p['lng'] = $ll[1]; }
    $p['nationality']   = trim($in['nationality'] ?? '');
    if ($m = v_plain($p['nationality'], 'nationality')) $err['nationality'] = $m;
    $p['qualification'] = trim($in['qualification'] ?? '');
    if ($m = v_plain($p['qualification'], 'qualification')) $err['qualification'] = $m;

    /* tickets: up to five, at least one; each may carry one PDF */
    $tickets = []; $oldT = $old['tickets'] ?? [];
    $names = array_slice((array)($in['ticket'] ?? []), 0, 5);
    $keep  = (array)($in['ticket_keep'] ?? []);
    for ($i = 0; $i < 5; $i++) {
        $nm = trim((string)($names[$i] ?? ''));
        if ($nm === '') continue;
        if (v_plain($nm, 'ticket')) { $err['tickets'] = 'Enter a valid ticket.'; continue; }
        $row = ['name' => $nm, 'file' => null, 'file_name' => null];
        $kept = (string)($keep[$i] ?? '');
        foreach ($oldT as $ot) if (!empty($ot['file']) && $ot['file'] === $kept) $row = ['name' => $nm, 'file' => $ot['file'], 'file_name' => $ot['file_name'] ?? 'ticket.pdf'];
        if (isset($files['ticket_file']['name'][$i]) && ($files['ticket_file']['error'][$i] ?? 4) !== UPLOAD_ERR_NO_FILE) {
            $f = ['name' => $files['ticket_file']['name'][$i], 'tmp_name' => $files['ticket_file']['tmp_name'][$i], 'size' => $files['ticket_file']['size'][$i], 'error' => $files['ticket_file']['error'][$i]];
            [$sv, $er, $orig] = save_upload($f, ['pdf'], 'Ticket PDF', MAX_PDF);
            if ($er) $err['tickets'] = $er; elseif ($sv) { $new[] = $sv; $row['file'] = $sv; $row['file_name'] = $orig; }
        }
        $tickets[] = $row;
    }
    if (!$tickets && empty($err['tickets'])) $err['tickets'] = 'Please enter at least one ticket value.';
    $p['tickets'] = $tickets;

    $exp = trim($in['experience'] ?? '');
    if (!v_whole($exp)) $err['experience'] = 'Enter a valid experience.';
    elseif (isset($p['age']) && (int)$exp >= $p['age']) $err['experience'] = 'Experience should be less than age.';
    else $p['experience'] = (int)$exp;
    $sal = trim($in['salary'] ?? '');
    if (!v_whole($sal) || (int)$sal < 1) $err['salary'] = 'Enter a valid salary.'; else $p['salary'] = (int)$sal;
    $p['emp_type'] = $in['emp_type'] ?? '';
    if (!in_array($p['emp_type'], SEEKER_EMP_TYPES(), true)) $err['emp_type'] = 'Enter a valid employment type.';
    $p['industries'] = array_values(array_intersect(INDUSTRIES(), (array)($in['industries'] ?? [])));
    if (!$p['industries']) $err['industries'] = 'Please pick at least one industry.';

    [$pic, $perr] = save_upload($files['picture'] ?? null, ['jpg', 'jpeg', 'png'], 'Picture', MAX_IMAGE);
    if ($pic) $new[] = $pic;
    if ($perr) $err['picture'] = $perr; elseif (!$pic && empty($old['picture'])) $err['picture'] = 'Upload your picture.';
    $p['picture'] = $pic ?: ($old['picture'] ?? null);
    [$cv, $cerr, $cvname] = save_upload($files['cv'] ?? null, ['pdf'], 'CV', MAX_PDF);
    if ($cv) { $new[] = $cv; $p['cv_size'] = (int)($files['cv']['size'] ?? 0); }
    if ($cerr) $err['cv'] = $cerr; elseif (!$cv && empty($old['cv'])) $err['cv'] = 'Upload your CV.';
    $p['cv'] = $cv ?: ($old['cv'] ?? null);
    $p['cv_name'] = $cv ? $cvname : ($old['cv_name'] ?? 'CV.pdf');
    if (!$cv) $p['cv_size'] = $old['cv_size'] ?? 0;

    /* optional extras (edited from the profile page) */
    $p['about'] = $old['about'] ?? ''; $p['work_type'] = $old['work_type'] ?? ''; $p['looking_for'] = $old['looking_for'] ?? [];
    if ($extras) {
        $p['about'] = trim($in['about'] ?? '');
        if (preg_match_all('/./us', $p['about']) > 500) $err['about'] = 'Character limit reached.';
        $p['work_type'] = $in['work_type'] ?? '';
        if ($p['work_type'] !== '' && !in_array($p['work_type'], WORKPLACES(), true)) $err['work_type'] = 'Enter a valid work type.';
        $p['looking_for'] = array_values(array_intersect(LOOKING_FOR(), (array)($in['looking_for'] ?? [])));
    }
    $p['updated'] = time();
    return [$err, $p, $new];
}
function seeker_commit(&$d, $uid, $p) {
    $i = user_index($d, $uid);
    $d['users'][$i]['profile'] = $p;
    $d['users'][$i]['name'] = $p['name'];
    $d['users'][$i]['profile_done'] = true;
    $d['users'][$i]['role'] = 'work';
    ensure_trial($d, $uid);
}

/* ---------------- employer ---------------- */
function employer_process($in, $files, $old, $u, $extras = false) {
    $err = []; $new = [];
    $e = [];
    $e['company'] = trim($in['company'] ?? '');
    if ($m = v_plain($e['company'], 'company name')) $err['company'] = $m;
    $e['location'] = trim($in['location'] ?? '');
    if (preg_match_all('/./us', $e['location']) < 2 || preg_match_all('/./us', $e['location']) > 255) $err['location'] = 'Enter a valid location.';
    $ll = v_latlng(trim($in['lat'] ?? ''), trim($in['lng'] ?? ''));
    if ($ll === false) $err['location'] = 'Enter a valid location.'; else { $e['lat'] = $ll[0]; $e['lng'] = $ll[1]; }
    $e['industry'] = $in['industry'] ?? '';
    if (!in_array($e['industry'], INDUSTRIES(), true)) $err['industry'] = 'Enter a valid industry.';
    $e['position'] = trim($in['position'] ?? '');
    if ($m = v_plain($e['position'], 'position')) $err['position'] = $m;
    $e['emp_type'] = $in['emp_type'] ?? '';
    if (!in_array($e['emp_type'], EMPLOYER_EMP_TYPES(), true)) $err['emp_type'] = 'Enter a valid employment type.';
    $sal = trim($in['salary'] ?? '');
    if (!v_whole($sal) || (int)$sal < 1) $err['salary'] = 'Enter a valid salary.'; else $e['salary'] = (int)$sal;
    $e['detail'] = trim($in['detail'] ?? '');
    if ($e['detail'] === '') $err['detail'] = 'Enter a valid job detail.';
    elseif (preg_match_all('/./us', $e['detail']) > 500) $err['detail'] = 'Character limit reached.';
    [$logo, $lerr] = save_upload($files['logo'] ?? null, ['jpg', 'jpeg', 'png'], 'Logo', MAX_IMAGE);
    if ($logo) $new[] = $logo;
    if ($lerr) $err['logo'] = $lerr; elseif (!$logo && empty($old['logo'])) $err['logo'] = 'Upload your logo.';
    $e['logo'] = $logo ?: ($old['logo'] ?? null);
    /* contact number + company email default to the account's phone and email (B8) */
    $e['contact'] = $extras ? preg_replace('/\D/', '', $in['contact'] ?? '') : ($old['contact'] ?? ($u['phone'] ?? ''));
    $e['company_email'] = $extras ? strtolower(trim($in['company_email'] ?? '')) : ($old['company_email'] ?? ($u['email'] ?? ''));
    if ($extras) {
        if (v_phone($e['contact'])) $err['contact'] = 'Enter a valid phone number.';
        if (v_email($e['company_email'])) $err['company_email'] = 'Enter a valid email.';
    }
    $e['updated'] = time();
    return [$err, $e, $new];
}
function employer_commit(&$d, $uid, $e) {
    $i = user_index($d, $uid);
    $d['users'][$i]['employer'] = $e;
    $d['users'][$i]['employer_done'] = true;
    $d['users'][$i]['role'] = 'hire';
    ensure_trial($d, $uid);
}

/* =====================================================================
   FIELD BLOCKS  (one block = one wizard screen = one field on the Edit profile page)
   ===================================================================== */
function fld_err($err, $k) { return isset($err[$k]) ? '<div class="field-error" data-server>' . e($err[$k]) . '</div>' : ''; }
function fld_text($name, $val, $ph, $err, $extra = '') {
    return '<input type="text" name="' . $name . '" value="' . e($val) . '" placeholder="' . e($ph) . '" maxlength="255" required ' . $extra . (isset($err[$name]) ? ' class="invalid"' : '') . '>' . fld_err($err, $name);
}
function fld_select($name, $list, $cur, $err, $ph = 'Choose one') {
    $h = '<select name="' . $name . '" required' . (isset($err[$name]) ? ' class="invalid"' : '') . '><option value="">' . e($ph) . '</option>';
    foreach ($list as $o) $h .= '<option' . ($o === $cur ? ' selected' : '') . '>' . e($o) . '</option>';
    return $h . '</select>' . fld_err($err, $name);
}
function fld_chips($name, $list, $cur, $single, $err, $msg) {
    $h = '<div class="chips" data-min="1"' . ($single ? ' data-single="1"' : '') . ' data-msg="' . e($msg) . '">';
    foreach ($list as $o)
        $h .= '<label class="chip"><input type="' . ($single ? 'radio' : 'checkbox') . '" name="' . $name . ($single ? '' : '[]') . '" value="' . e($o) . '"'
            . (in_array($o, (array)$cur, true) ? ' checked' : '') . '><span>' . e($o) . '</span></label>';
    return $h . '</div>' . fld_err($err, $name);
}
function fld_map($addr, $lat, $lng, $err) {
    ob_start(); ?>
    <div class="mapfield">
      <input type="text" name="location" class="mf-addr<?= isset($err['location']) ? ' invalid' : '' ?>" value="<?= e($addr) ?>" placeholder="Type an address or choose it on the map" maxlength="255" required>
      <?= fld_err($err, 'location') ?>
      <div class="mapbar">
        <input type="text" class="mf-q" placeholder="Search a place, e.g. Navrangpura Ahmedabad" autocomplete="off">
        <button type="button" class="btn sm mf-go">Search</button>
      </div>
      <button type="button" class="btn sm ghost mf-me" style="margin-top:8px">📍 Use my current location</button>
      <div class="mf-map" id="map<?= mt_rand(100, 99999) ?>"></div>
      <div class="hint mf-hint">Tap the map or drag the pin to set the exact place.</div>
      <input type="hidden" name="lat" class="mf-lat" value="<?= e($lat) ?>"><input type="hidden" name="lng" class="mf-lng" value="<?= e($lng) ?>">
    </div>
    <?php return ob_get_clean();
}
/* profile picture / logo with crop (crop.js turns the chosen photo into a square of at most 1 MB) */
function fld_crop($name, $src, $err, $required, $label, $ph = '📷') {
    $h = '<div class="cropfield" data-name="' . $name . '"><div class="pic-pick">'
       . '<img class="avatar big cf-prev" alt=""' . ($src ? ' src="' . e($src) . '"' : ' style="display:none"') . '>'
       . '<div class="avatar big ph cf-ph"' . ($src ? ' style="display:none"' : '') . '>' . $ph . '</div>'
       . '<div class="cf-btns"><label class="btn sm ghost">Choose ' . e($label) . '<input type="file" class="cf-input" name="' . $name . '" accept="image/png,image/jpeg"' . ($required && !$src ? ' required' : '') . ' hidden></label>'
       . '<label class="btn sm ghost">📷 Camera<input type="file" class="cf-cam" accept="image/*" capture="user" hidden></label></div></div>'
       . '<div class="hint">JPG or PNG. It is cropped to a square and reduced to at most 1 MB.</div></div>' . fld_err($err, $name);
    return $h;
}
function seeker_blocks($v, $err, $old, $extras = false) {
    $tick = '';
    $oldT = $v['tickets'] ?? [];
    for ($i = 0; $i < 5; $i++) {
        $t = $oldT[$i] ?? ['name' => '', 'file' => null, 'file_name' => null];
        $tick .= '<div class="tk"><input type="text" name="ticket[]" value="' . e($t['name']) . '" placeholder="Ticket ' . ($i + 1) . ($i ? ' (optional)' : ' e.g. White Card, Forklift licence') . '" maxlength="255">'
               . '<label class="tkfile">' . ($t['file'] ? '📎 ' . e($t['file_name'] ?: 'ticket.pdf') : '📎 Attach PDF (optional)')
               . '<input type="file" name="ticket_file[]" accept="application/pdf,.pdf" hidden></label>'
               . '<input type="hidden" name="ticket_keep[]" value="' . e($t['file'] ?? '') . '"></div>';
    }
    $B = [];
    $B['name'] = ['What is your name?', 'Employers see this first.', fld_text('name', $v['name'] ?? '', 'e.g. Ekta Patel', $err), ['name']];
    $B['age'] = ['How old are you?', '', '<input type="number" name="age" value="' . e($v['age'] ?? '') . '" min="14" max="90" placeholder="e.g. 24" required' . (isset($err['age']) ? ' class="invalid"' : '') . '>' . fld_err($err, 'age'), ['age']];
    $B['location'] = ['Where are you located?', 'Type your address and pin it on the map.', fld_map($v['location'] ?? '', $v['lat'] ?? '', $v['lng'] ?? '', $err), ['location']];
    $B['nationality'] = ['What is your nationality?', '', fld_text('nationality', $v['nationality'] ?? '', 'Start typing...', $err, 'list="nat"') . '<datalist id="nat">' . implode('', array_map(fn($n) => '<option value="' . e($n) . '">', NATIONALITIES())) . '</datalist>', ['nationality']];
    $B['qualification'] = ['What is your qualification?', 'Your highest qualification.', fld_text('qualification', $v['qualification'] ?? '', "e.g. Bachelor's Degree", $err, 'list="qual"') . '<datalist id="qual">' . implode('', array_map(fn($n) => '<option value="' . e($n) . '">', QUALIFICATIONS())) . '</datalist>', ['qualification']];
    $B['tickets'] = ['Do you hold any tickets?', 'Work licences or certificates. Enter up to five (at least one) and attach a PDF to each if you have it.', '<div class="tickets" data-need="1">' . $tick . '</div>' . fld_err($err, 'tickets'), ['tickets']];
    $B['experience'] = ['How many years of experience do you have?', 'Whole years. It must be less than your age.', '<input type="number" name="experience" value="' . e($v['experience'] ?? '') . '" min="0" max="80" placeholder="e.g. 2" data-lt="age" required' . (isset($err['experience']) ? ' class="invalid"' : '') . '>' . fld_err($err, 'experience'), ['experience']];
    $B['salary'] = ['What is your expected salary?', CURRENCY . ' per month, numbers only.', '<input type="number" name="salary" value="' . e($v['salary'] ?? '') . '" min="1" placeholder="e.g. 25000" required' . (isset($err['salary']) ? ' class="invalid"' : '') . '>' . fld_err($err, 'salary'), ['salary']];
    $B['emp_type'] = ['What employment type do you want?', 'Choose one.', fld_chips('emp_type', SEEKER_EMP_TYPES(), seeker_emp($v), true, $err, 'Pick an employment type.'), ['emp_type']];
    $B['industries'] = ['Which industries interest you?', 'Choose one or more. We show matching jobs first.', fld_chips('industries', INDUSTRIES(), $v['industries'] ?? [], false, $err, 'Please pick at least one industry.'), ['industries']];
    $has = !empty($old['picture']);
    $B['picture'] = ['Add your profile picture', 'Choose a photo, crop it, and you are done.', fld_crop('picture', $has ? 'file.php?t=pic&v=' . (int)($old['updated'] ?? 0) : '', $err, true, 'photo'), ['picture']];
    $hasCv = !empty($old['cv']);
    $B['cv'] = ['Upload your CV', 'PDF only, up to 5 MB.', '<input type="file" name="cv" id="cvfile" accept="application/pdf,.pdf"' . ($hasCv ? '' : ' required') . (isset($err['cv']) ? ' class="invalid"' : '') . '>'
        . '<div class="fileinfo" id="cvinfo">' . ($hasCv ? '📄 ' . e($old['cv_name'] ?? 'CV.pdf') . ' · ' . e(file_size_text((int)($old['cv_size'] ?? 0))) : '') . '</div>'
        . ($hasCv ? '<div class="hint">Choose a file only if you want to replace your current CV.</div>' : '') . fld_err($err, 'cv'), ['cv']];
    if ($extras) {
        $B['about'] = ['About you', 'Optional.', '<textarea name="about" rows="3" maxlength="500" placeholder="A few words about you">' . e($v['about'] ?? '') . '</textarea>' . fld_err($err, 'about'), ['about']];
        $B['work_type'] = ['Work type', 'Optional.', '<select name="work_type"><option value="">Not set</option>' . implode('', array_map(fn($w) => '<option' . (($v['work_type'] ?? '') === $w ? ' selected' : '') . '>' . e($w) . '</option>', WORKPLACES())) . '</select>', ['work_type']];
        $lf = '<div class="chips" data-min="0">';
        foreach (LOOKING_FOR() as $o) $lf .= '<label class="chip"><input type="checkbox" name="looking_for[]" value="' . e($o) . '"' . (in_array($o, $v['looking_for'] ?? [], true) ? ' checked' : '') . '><span>' . e($o) . '</span></label>';
        $B['looking_for'] = ['What I look for in a company', 'Optional. Pick any.', $lf . '</div>', ['looking_for']];
    }
    return $B;
}
function employer_blocks($v, $err, $old, $extras = false) {
    $B = [];
    $B['company'] = ['What is your company name?', 'Job seekers see this on your jobs.', fld_text('company', $v['company'] ?? '', 'e.g. Patel Traders', $err), ['company']];
    $B['location'] = ['Where is your company?', 'Type the address and pin it on the map.', fld_map($v['location'] ?? '', $v['lat'] ?? '', $v['lng'] ?? '', $err), ['location']];
    $B['industry'] = ['Which industry are you in?', '', fld_select('industry', INDUSTRIES(), $v['industry'] ?? '', $err), ['industry']];
    $B['position'] = ['What is your position?', 'Your role in the company, e.g. HR Manager.', fld_text('position', $v['position'] ?? '', 'e.g. HR Manager', $err), ['position']];
    $B['emp_type'] = ['What employment type do you hire for?', 'Choose one.', fld_chips('emp_type', EMPLOYER_EMP_TYPES(), $v['emp_type'] ?? '', true, $err, 'Pick an employment type.'), ['emp_type']];
    $B['salary'] = ['What salary do you offer?', CURRENCY . ' per month, numbers only.', '<input type="number" name="salary" value="' . e($v['salary'] ?? '') . '" min="1" placeholder="e.g. 30000" required' . (isset($err['salary']) ? ' class="invalid"' : '') . '>' . fld_err($err, 'salary'), ['salary']];
    $B['detail'] = ['Tell us what you hire for', 'A short description of the people your company hires.', '<textarea name="detail" rows="4" maxlength="500" placeholder="e.g. We hire sales executives for our retail stores" required' . (isset($err['detail']) ? ' class="invalid"' : '') . '>' . e($v['detail'] ?? '') . '</textarea>' . fld_err($err, 'detail'), ['detail']];
    $has = !empty($old['logo']);
    $B['logo'] = ['Add your company logo', 'Choose an image, crop it, and you are done.', fld_crop('logo', $has ? 'file.php?t=logo&v=' . (int)($old['updated'] ?? 0) : '', $err, true, 'logo', '🏢'), ['logo']];
    if ($extras) {
        $B['contact'] = ['Contact number', 'Shown to people you interview.', '<input type="tel" name="contact" value="' . e($v['contact'] ?? '') . '" placeholder="Phone number" required' . (isset($err['contact']) ? ' class="invalid"' : '') . '>' . fld_err($err, 'contact'), ['contact']];
        $B['company_email'] = ['Company email', '', '<input type="email" name="company_email" value="' . e($v['company_email'] ?? '') . '" placeholder="hr@company.com" required' . (isset($err['company_email']) ? ' class="invalid"' : '') . '>' . fld_err($err, 'company_email'), ['company_email']];
    }
    return $B;
}

/* =====================================================================
   WIZARD PAGE  (one question per screen). $blocks = seeker_blocks() / employer_blocks()
   ===================================================================== */
function wizard_page($title, $blocks, $err, $finishLabel, $notice = '') {
    $start = 1; $n = 0;
    foreach ($blocks as $b) { $n++; foreach ($b[3] as $f) if (isset($err[$f]) && $start === 1) $start = $n; }
    if ($err) { $first = null; $n = 0; foreach ($blocks as $b) { $n++; foreach ($b[3] as $f) if (isset($err[$f]) && $first === null) $first = $n; } $start = $first ?? 1; }
    app_head($title);
    echo '<link rel="stylesheet" href="vendor/leaflet/leaflet.css">';
    echo '<div class="wiz-top"><a href="logout.php" class="back">‹ Log out</a><span id="stepLabel" class="muted">Step 1 of ' . count($blocks) . '</span></div><div class="bar"><i id="bar"></i></div>';
    if ($notice) echo '<div class="success" style="margin-top:12px">' . e($notice) . '</div>';
    echo '<form method="post" enctype="multipart/form-data" id="wiz" novalidate>' . csrf_field();
    foreach ($blocks as $k => $b) {
        echo '<section class="wstep" data-key="' . e($k) . '"><h1>' . e($b[0]) . '</h1>' . ($b[1] ? '<p class="lead">' . e($b[1]) . '</p>' : '') . '<div class="wfields">' . $b[2] . '</div></section>';
    }
    echo '<div class="hint warn" id="chipMsg"></div><div class="wiz-btns"><button type="button" class="btn ghost" id="prev">Back</button>'
       . '<button type="button" class="btn" id="next">Next</button><button type="submit" class="btn" id="finish">' . e($finishLabel) . '</button></div></form>';
    echo '<script>window.WIZ={start:' . (int)$start . '};</script><script src="vendor/leaflet/leaflet.js"></script><script src="mapfield.js"></script><script src="crop.js"></script><script src="wizard.js"></script>';
    app_foot();
}

/* values to show again after a failed submit */
function seeker_val_from_post($in, $old) {
    $t = [];
    foreach (array_slice((array)($in['ticket'] ?? []), 0, 5) as $i => $nm) {
        $keep = (array)($in['ticket_keep'] ?? []);
        $f = null; $fn = null;
        foreach ($old['tickets'] ?? [] as $ot) if (!empty($ot['file']) && $ot['file'] === ($keep[$i] ?? '')) { $f = $ot['file']; $fn = $ot['file_name']; }
        $t[] = ['name' => (string)$nm, 'file' => $f, 'file_name' => $fn];
    }
    return ['name' => $in['name'] ?? '', 'age' => $in['age'] ?? '', 'location' => $in['location'] ?? '', 'lat' => $in['lat'] ?? '', 'lng' => $in['lng'] ?? '',
            'nationality' => $in['nationality'] ?? '', 'qualification' => $in['qualification'] ?? '', 'tickets' => $t, 'experience' => $in['experience'] ?? '',
            'salary' => $in['salary'] ?? '', 'emp_type' => $in['emp_type'] ?? '', 'industries' => (array)($in['industries'] ?? []),
            'about' => $in['about'] ?? ($old['about'] ?? ''), 'work_type' => $in['work_type'] ?? ($old['work_type'] ?? ''), 'looking_for' => (array)($in['looking_for'] ?? ($old['looking_for'] ?? []))];
}
/* delete uploaded files that the new profile no longer uses */
function seeker_cleanup($old, $new) {
    $use = array_filter([$new['picture'] ?? null, $new['cv'] ?? null]);
    foreach ($new['tickets'] ?? [] as $t) if (!empty($t['file'])) $use[] = $t['file'];
    $was = array_filter([$old['picture'] ?? null, $old['cv'] ?? null]);
    foreach ($old['tickets'] ?? [] as $t) if (!empty($t['file'])) $was[] = $t['file'];
    foreach ($was as $f) if (!in_array($f, $use, true)) remove_upload($f);
}
function flash_set($m) { $_SESSION['flash'] = $m; }
function flash_get() { $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $m; }

/* =====================================================================
   PROFILE TAB PIECES  (client doc K1): picture + name + menu
   ===================================================================== */
function profile_header($u, $flash = '') {
    $isEmp = user_role($u) === 'hire';
    $name = display_name($u);
    $src = $isEmp ? logo_src($u) : pic_src($u);
    echo '<div class="prof-top"><form method="post" action="profile_media.php" enctype="multipart/form-data" class="cropfield picchange" data-name="picture">' . csrf_field()
       . '<input type="hidden" name="action" value="pic">'
       . '<div class="picwrap">' . ($src ? '<img class="avatar big cf-prev" src="' . e($src) . '" alt="">' : '<div class="avatar big ph cf-ph">' . e(strtoupper(substr($name, 0, 1))) . '</div><img class="avatar big cf-prev" alt="" style="display:none">')
       . '<label class="picedit" title="Change ' . ($isEmp ? 'logo' : 'picture') . '">✎<input type="file" class="cf-input" name="picture" accept="image/png,image/jpeg" hidden></label></div></form>'
       . '<h1>' . e($name) . '</h1><div class="muted">' . ($isEmp ? 'Employer' : e(($u['profile']['location'] ?? '') ?: 'Job seeker')) . '</div></div>';
    if ($flash !== '') echo $flash[0] === '!' ? '<div class="error">' . e(substr($flash, 1)) . '</div>' : '<div class="success">' . e($flash) . '</div>';
    echo '<script>document.addEventListener("DOMContentLoaded",function(){var f=document.querySelector(".picchange");if(f){f.querySelector(".cf-input").addEventListener("change",function(e){if(!e.isTrusted)f.submit();});}});</script>';
    echo '<script src="crop.js"></script>';
}
function profile_menu() {
    echo '<div class="menu">'
       . '<a href="edit_profile.php"><span class="mi">✏️</span><span>Edit profile</span><i>›</i></a>'
       . '<a href="notify_settings.php"><span class="mi">🔔</span><span>Push notification</span><i>›</i></a>'
       . '<a href="plans.php"><span class="mi">💎</span><span>Update plan</span><i>›</i></a>'
       . '<form method="post" action="switch.php">' . csrf_field() . '<button type="submit"><span class="mi">🔁</span><span>Switch user</span><i>›</i></button></form>'
       . '<a href="logout.php" class="out"><span class="mi">🚪</span><span>Sign out</span><i>›</i></a></div>';
}
