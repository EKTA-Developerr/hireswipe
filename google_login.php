<?php
/* Sign in with Google (client document A7). Needs a Google OAuth client:
   put GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in config.local.php (see README). Without them the button is hidden. */
require __DIR__ . '/config.php';

function g_fail($msg) { header_html('Google sign in'); echo '<div class="error">' . e($msg) . '</div><div class="links"><a href="login.php">Back to sign in</a></div>'; footer_html(); exit; }
function g_http($url, $post = null, $bearer = null) {
    $headers = $bearer ? ['Authorization: Bearer ' . $bearer] : [];
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $headers]);
        if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $r = curl_exec($c); curl_close($c);
    } else {
        $opt = ['http' => ['method' => $post !== null ? 'POST' : 'GET', 'timeout' => 15, 'ignore_errors' => true,
                'header' => implode("\r\n", array_merge($headers, $post !== null ? ['Content-Type: application/x-www-form-urlencoded'] : [])),
                'content' => $post !== null ? http_build_query($post) : '']];
        $r = @file_get_contents($url, false, stream_context_create($opt));
    }
    return is_string($r) ? json_decode($r, true) : null;
}
if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') g_fail('Google sign in is not set up yet. Please sign in with your email.');

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$redirect = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['SCRIPT_NAME'];

if (!isset($_GET['code'])) {
    $_SESSION['g_state'] = bin2hex(random_bytes(16));
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => GOOGLE_CLIENT_ID, 'redirect_uri' => $redirect, 'response_type' => 'code',
        'scope' => 'openid email profile', 'state' => $_SESSION['g_state'], 'prompt' => 'select_account']));
    exit;
}
if (!hash_equals($_SESSION['g_state'] ?? '', (string)($_GET['state'] ?? ''))) g_fail('Your session expired. Please try again.');
unset($_SESSION['g_state']);
$tok = g_http('https://oauth2.googleapis.com/token', ['code' => $_GET['code'], 'client_id' => GOOGLE_CLIENT_ID, 'client_secret' => GOOGLE_CLIENT_SECRET,
                                                      'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
if (empty($tok['access_token'])) g_fail('Something went wrong please try again later.');
$info = g_http('https://openidconnect.googleapis.com/v1/userinfo', null, $tok['access_token']);
$email = strtolower(trim($info['email'] ?? ''));
if ($email === '' || empty($info['email_verified'])) g_fail('Your Google email could not be verified.');

$uid = db_update(function (&$d) use ($email, $info) {
    $u = find_user($d, 'email', $email);
    if ($u) return $u['id'];
    $first = trim($info['given_name'] ?? ''); $last = trim($info['family_name'] ?? '');
    $name = trim($first . ' ' . $last) ?: ($info['name'] ?? explode('@', $email)[0]);
    $id = (int)(time() . random_int(100, 999));
    $d['users'][] = ['id' => $id, 'name' => $name, 'first_name' => $first, 'last_name' => $last, 'phone' => null, 'email' => $email,
                     'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'sign_in' => 'google', 'created_at' => date('c'), 'role' => null];
    ensure_trial($d, $id);
    return $id;
});
session_regenerate_id(true);
$_SESSION['user_id'] = $uid;
header('Location: dashboard.php');
