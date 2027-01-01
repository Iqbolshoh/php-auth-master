<?php
session_start();

include '../config.php';
$query = new Database();

$query->delete('active_sessions', 'session_token = ?', [session_id()]);

session_unset();
$_SESSION = [];
session_destroy();
session_write_close();

// 'username' is cleared too for cookies set by older versions
foreach (['session_token', 'username'] as $cookie) {
    if (isset($_COOKIE[$cookie])) {
        set_auth_cookie($cookie, '', time() - 3600);
    }
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

header("Location: " . SITE_PATH . "/login/");
exit;
