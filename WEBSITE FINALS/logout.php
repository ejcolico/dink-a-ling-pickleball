<?php
// Log out: clear the session completely, then go back to the login page.
session_start();

$_SESSION = [];          // empty all session values
session_destroy();       // delete the session on the server

// Start a fresh session just to carry the "logged out" message
session_start();
require_once 'includes/functions.php';
set_flash('info', 'You have been logged out. See you on the court!');

header("Location: login.php");
exit;
