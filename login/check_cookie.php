<?php
session_start();

include '../config.php';
$query = new Database();

if (!empty($_SESSION['loggedin']) && isset(ROLES[$_SESSION['user']['role']])) {
    header("Location: " . SITE_PATH . ROLES[$_SESSION['user']['role']]);
    exit;
}

// Remember me: the session_token cookie is only trusted when it matches a row in
// active_sessions, and the user is loaded from that row (never from a cookie value).
$token = $_COOKIE['session_token'] ?? '';
if ($token !== '') {
    $active_session = preg_match('/^[A-Za-z0-9,-]{22,128}$/', $token)
        ? ($query->select('active_sessions', '*', 'session_token = ?', [$token])[0] ?? null)
        : null;
    $user = $active_session
        ? ($query->select('users', '*', 'id = ?', [$active_session['user_id']])[0] ?? null)
        : null;

    if ($user && isset(ROLES[$user['role']])) {
        if (session_id() !== $token) {
            session_write_close();
            session_id($token);
            session_start();
        }
        unset($user['password']);
        $_SESSION['loggedin'] = true;
        $_SESSION['user'] = $user;

        $query->update('active_sessions', ['last_activity' => date('Y-m-d H:i:s')], 'session_token = ?', [$token]);

        header('Location: ' . SITE_PATH . ROLES[$user['role']]);
        exit;
    }

    // Unknown or revoked token: forget it
    set_auth_cookie('session_token', '', time() - 3600);
}
