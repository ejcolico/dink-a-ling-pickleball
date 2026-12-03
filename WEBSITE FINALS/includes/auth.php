<?php
// Starts the session and holds the login checks (route guards).
// Include this at the VERY TOP of every page, before any HTML,
// because session_start() and header() only work before output.

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';


// Is someone logged in right now?
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

// Where each role lands after logging in
function dashboard_link() {
    if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
        return 'manager/dashboard.php';
    }
    return 'player/dashboard.php';
}

// Save the user's info into the session after login or registration
function login_user($user_id, $full_name, $role, $avatar_path) {
    // New session id on login so an old/stolen session id can't be reused
    session_regenerate_id(true);

    $_SESSION['user_id'] = $user_id;
    $_SESSION['full_name'] = $full_name;
    $_SESSION['role'] = $role;
    $_SESSION['avatar_path'] = $avatar_path;
}


// ROUTE GUARDS
// $base is '' for pages in the main folder, '../' for pages inside player/ or manager/

// Page needs ANY logged-in user (e.g. profile.php)
function require_login($base = '') {
    if (!is_logged_in()) {
        // Remember the page they wanted (e.g. book_court.php?court_id=3)
        // so login.php can send them back there afterwards
        if ($_SERVER['REQUEST_METHOD'] == 'GET') {
            $_SESSION['return_to'] = $_SERVER['REQUEST_URI'];
        }
        set_flash('warning', 'Please log in first.');
        header("Location: " . $base . "login.php");
        exit;
    }
}

// Page needs a specific role: 'player' or 'manager'
function require_role($role, $base = '') {
    require_login($base);

    if ($_SESSION['role'] != $role) {
        if ($role == 'manager') {
            set_flash('danger', 'That page is only for venue managers.');
        } else {
            set_flash('danger', 'That page is only for players.');
        }
        // Send them to their own dashboard instead
        header("Location: " . $base . dashboard_link());
        exit;
    }
}

// Login/register pages: if already logged in, skip straight to the dashboard
function redirect_if_logged_in($base = '') {
    if (is_logged_in()) {
        header("Location: " . $base . dashboard_link());
        exit;
    }
}
