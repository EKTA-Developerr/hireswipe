# HireSwipe (Phase 1)

*Efficient recruitment processes*

Swipe-style job matching for employers and job seekers. PHP 8 + MySQL, mobile-first (works at 360 px).

## Run it (XAMPP / WAMP)
1. Start **Apache** and **MySQL**.
2. Put this folder in `htdocs/HireSwipe`.
3. Nothing to configure for XAMPP (default `root`, empty password is used). If your MySQL has a password, copy `db_config.sample.php` to `db_config.php` and edit it.
4. Open `http://localhost/HireSwipe/signup.php` – the database `hireswipe` and all tables are created on the first page load.
   (Or import `database.sql` in phpMyAdmin: tables + industries + sample data.)
5. Optional sample data: open `http://localhost/HireSwipe/seed_demo.php` (copies demo pictures/logos/CV into `uploads/`).
   **Delete `seed_demo.php`, `random_profiles.php`, `seed_lib.php`, `demo_assets/` before going live.**

Sample logins (password `demo123`): `employer@demo.local`, `employer2@demo.local`, `both@demo.local` (has both profiles), `demo1@demo.local` … `demo8@demo.local` (job seekers).

## What is in Phase 1
| Area | Where |
|---|---|
| Sign up (confirm password), sign in/out, forgot/reset password, OTP login (test OTP shown on screen), Google login | `signup.php`, `login.php`, `otp_login.php`, `forgot.php`, `google_login.php` |
| Role selection, switch user (one account, two profiles) | `dashboard.php`, `switch.php` |
| Employer wizard (8 steps) / job seeker wizard (12 steps, crop picture ≤1 MB, CV PDF, max 5 tickets) | `employer_setup.php`, `setup.php` |
| Seeker Home swipe cards, Apply tab (Invited / Applied / More jobs, debounced search, 10 per page) | `home.php`, `apply.php` |
| Employer Home swipe cards, Post / edit / soft-delete job | `hire.php`, `postjob.php` |
| Employer Search (People / Job / Invited / Applied, Invite button) | `search.php` |
| Interviews (created on a match or accepted invitation; the employer then schedules date and time; Jitsi link) | `interview.php`, `meet.php` |
| Notification bell + Notification Center (switches are saved) | `notify.php`, `notify_settings.php` |
| Profile: change picture, Edit Basic Details, CV update, Switch User, Sign out | `profile.php`, `account.php`, `edit_profile.php` |
| 14-day free trial, Monthly / Quarterly / Yearly plans | `plans.php` |

Security: password hashing, prepared statements (PDO), CSRF token on every form, output escaping, file type + size checks (images ≤ 1 MB, PDF ≤ 5 MB), uploads served through `file.php` with access rules, friendly error page (no raw PHP/DB errors).

Google login: create `config.local.php` with `define('GOOGLE_CLIENT_ID', '...'); define('GOOGLE_CLIENT_SECRET', '...');` – the button only shows when keys exist.

## Assumptions (to confirm with the client)
- Plan prices are placeholders (₹499 / ₹1,299 / ₹4,499); no real payment in Phase 1 – choosing a plan activates it.
- OTP is a test OTP shown on screen; real SMS needs a provider.
- A match = both sides interested in the same job → an interview is created and waits ("Awaiting schedule"). The employer picks a date and time with **Schedule now**, then the job seeker is notified and both see the Jitsi video link.
- An employer invitation must be for one of their open jobs; the same person cannot be invited twice for the same job.
- A job seeker's rejected jobs never come back (use "Reset skipped jobs" on the profile page to see them again).
- Deleting a job is a soft delete (kept in the database, hidden everywhere).
- Tickets = optional certificates (PDF allowed) listed on the seeker profile.
- Storage: searchable columns + a JSON `data` column per row (kept from the original project).

## Design
Orange accent theme (`style.css`), mobile-first: bottom tab bar on phones, side menu on laptops.

## Tests
Run flows were verified with Playwright on a 390×844 and 360×740 viewport: signup/wizards/validation messages, post/edit/delete job, swipe, match → interview, invite/accept/decline, apply + search, switch user, notification persistence, trial expiry → plans.

## User guide
See `docs/USER_GUIDE.md` (with screenshots in `docs/screenshots/`).
