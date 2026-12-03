EKTA JOB APP  (PHP + MySQL database)
=======================================
RUN:    1) start MySQL (XAMPP / WAMP -> Start Apache + MySQL)
        2) put the Ekta folder in htdocs and open  http://localhost/Ekta/signup.php
        (or with PHP only:  php -S localhost:8000  - MySQL must be running)
SERVER: upload to /var/www/your_domain/Ekta/ and make the folder writable:
        sudo chown -R www-data:www-data /var/www/your_domain/Ekta

BOTTOM NAVIGATION
  Employer :  Home | Post Job | Interview | Profile
  Job seeker: Home | Apply    | Interview | Profile

POST JOB  (postjob.php)
  Job title, Company, Employee type, Job type (industry), Work place (On-site / Hybrid / Remote),
  Job location with a REAL MAP (OpenStreetMap: search a place, tap the map, drag the pin, or use my
  location), Experience, Expected salary (min / max), Description, Requirements.
  A posted job shows on the job seekers' home page immediately. Below the form: My posted jobs
  (edit / close / delete) and the applicants of each job with an "Interview" button.
  The map needs internet on the user's device (tiles + place search come from OpenStreetMap).

INTERVIEW  (interview.php, interview_new.php, meet.php)
  * Tabs: Yesterday | Live (today) | Tomorrow | All. LIVE NOW interviews are highlighted.
  * Schedule: employer picks a candidate (shortlisted or applied), job, date, time, duration.
    A Meeting ID (like k7m-4xqd-p9r) and a video link are created automatically.
  * Join: "Join now" button, or type a Meeting ID in "Join with meeting ID".
    Joining opens 15 minutes before the start. Video rooms use free Jitsi (meet.jit.si).
    To use your own Jitsi server, change MEET_BASE() in config.php.
  * The candidate gets a notification and sees the interview in their own Interview tab.
  * Time zone: Asia/Kolkata (change the first line of config.php).

EMPLOYER HOME (hire.php): candidate swipe cards (right / tick = select, left / X = reject, undo),
  search by name + location + industry, notification bell. Shortlist link at the top.
HOME PAGES: search box + notification bell for both employer and job seeker.

TRY IT NOW (demo data)
  1. Open  seed_demo.php   (adds 8 candidates, 1 employer, jobs, applicants and interviews)
  2. Employer: employer@demo.local / demo123      Job seeker: demo1@demo.local / demo123
  DELETE seed_demo.php and demo_assets/ before going live.

NEW FILES:      postjob.php interview.php interview_new.php meet.php hire.php shortlist.php account.php
                cswipe.php notify.php ui.js seed_demo.php vendor/leaflet/ (map library, BSD license)
CHANGED FILES:  config.php style.css home.php dashboard.php file.php apply.php profile.php setup.php
NOTES: OTP and reset links are shown on screen (demo). Send them by SMS / email before going live.
       Data is stored in data.php (starts with die(), not readable from the browser).

MERGED WITH ekta_auth (validation)
  Added: validation.js (live red errors + Show/Hide password), server checks v_name/v_phone/v_email/v_pass
  in config.php, used by signup/login/otp_login/forgot/reset. Error styles added to style.css.
  The old ekta_auth dashboard/post.php are replaced by the 4-tab app (Home | Post Job | Interview | Profile).

RANDOM JOB PROFILES
  random_profiles.php (adds 12 random job seekers), random_profiles.php?n=30 (up to 100).
  Login: random1@demo.local / demo123. Removed together with the demo data (seed_demo.php?remove=1).
  DELETE random_profiles.php before going live.

MOBILE-APP LOOK
  Every screen is styled like a native mobile app: purple gradient header with the page title, white rounded cards
  that overlap the header, rounded bottom tab bar (active tab = gradient icon), splash-style login/signup with a
  white bottom sheet, big rounded buttons and inputs, soft shadows and fade-in animation.
  Phones: full screen.  Tablet / desktop: the same app shown phone-sized in the middle of the page.
  All styling is in style.css (last section "MOBILE-APP LOOK").

WEB APP VERSION
  Same features, same PHP code and data. Only the look changed for laptop / desktop screens (width 960px+):
  left sidebar menu (Home | Apply/Post Job | Interview | Profile + user box + Logout), wide 2-3 column cards,
  centred swipe stage, and a split-screen login / signup (brand panel on the left, form on the right).
  Phones still get the compact app layout. Changes: style.css (last section "WEB APP LAYOUT") and config.php
  (header_html and app_foot only).

SETUP WIZARD (setup.php)
  4-step profile setup redesigned: step tabs (About you / Education / Preferences / Photo & CV with green ticks),
  white form card over the gradient header, 2-column fields on desktop, tick-style chips, dashed upload boxes.
  Same fields, same validation, same saving code.


DATABASE (MySQL / MariaDB)  -  NEW
  The app now saves everything in a MySQL database instead of the data.php file.
  Settings: db_config.php  (default = XAMPP: host 127.0.0.1, user root, empty password, database "ekta").
  On the first page load the database "ekta" and its tables are created automatically.
  Tables: users, jobs, interviews, otps, resets   (see database.sql; open phpMyAdmin -> ekta to see the data).
  Every table keeps searchable columns (id, name, email, phone, role, title, status ...) plus a "data" column
  with the full record, so all the pages work exactly as before.
  Old data: if a data.php file from the older version is in the folder, it is copied into MySQL once
  and renamed to data.php.imported.
  Photos and CVs are still saved as files in the uploads/ folder (the database stores only their file names).
  Needs PHP with the pdo_mysql extension (already enabled in XAMPP / WAMP).
  Hosting (cPanel): create a database + user there, then put the details in db_config.php.
  If MySQL is off or the details are wrong, a "Database not connected" page explains what to check.
