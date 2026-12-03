<?php
// Shared top of every page: <head>, Bootstrap and the navbar.
// Before including this file, a page can set:
//   $pageTitle  - text in the browser tab
//   $activePage - which nav link to highlight: home, courts, openplays, about, dashboard, profile, login, register
//   $base       - '' for main-folder pages, '../' for pages inside player/ or manager/
// Layout comes from Bootstrap 5.2.3; our brand colors and logo font are in assets/css/style.css.

require_once __DIR__ . '/auth.php';

if (!isset($pageTitle)) {
    $pageTitle = 'Play Together: Sports Hub & Community';
}
if (!isset($activePage)) {
    $activePage = '';
}
if (!isset($base)) {
    $base = '';
}

// Adds Bootstrap's "active" class to the link of the page we're on
function nav_active($page, $activePage) {
    if ($page == $activePage) {
        return 'active';
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> | Dink-a-Ling</title>

    <!-- Bootstrap 5.2.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <!-- Fredoka font for the Dink-a-Ling logo -->
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome 6 Free (for the paddle icon) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- Our own colors (loaded last so it sits on top of Bootstrap) -->
    <link href="<?php echo $base; ?>assets/css/style.css" rel="stylesheet">
</head>
<!-- d-flex + min-vh-100 + flex-grow-1 on <main> keep the footer at the bottom of short pages -->
<body class="d-flex flex-column min-vh-100">

<header class="sticky-top d-print-none">
    <nav class="navbar navbar-expand-lg bg-sky">
        <div class="container">
            <a class="navbar-brand brand-logo fs-3" href="<?php echo $base; ?>index.php"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                    aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
                <!-- Links everyone sees -->
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link <?php echo nav_active('home', $activePage); ?>" href="<?php echo $base; ?>index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo nav_active('courts', $activePage); ?>" href="<?php echo $base; ?>courts.php">Courts</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo nav_active('openplays', $activePage); ?>" href="<?php echo $base; ?>open_plays.php">Open Plays</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo nav_active('about', $activePage); ?>" href="<?php echo $base; ?>about.php">About</a>
                    </li>
                </ul>

                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <?php if (!is_logged_in()) { ?>
                        <!-- GUEST -->
                        <li class="nav-item">
                            <a class="nav-link <?php echo nav_active('login', $activePage); ?>" href="<?php echo $base; ?>login.php">Log In</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo nav_active('register', $activePage); ?>" href="<?php echo $base; ?>register_player.php">Register</a>
                        </li>

                    <?php } elseif ($_SESSION['role'] == 'player') { ?>
                        <!-- PLAYER: dashboard with quick links to its sections -->
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle <?php echo nav_active('dashboard', $activePage); ?>" href="#"
                               role="button" data-bs-toggle="dropdown" aria-expanded="false">My Dashboard</a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="<?php echo $base; ?>player/dashboard.php">Dashboard Home</a></li>
                                <li><a class="dropdown-item" href="<?php echo $base; ?>player/dashboard.php#upcoming">Upcoming Bookings</a></li>
                                <li><a class="dropdown-item" href="<?php echo $base; ?>player/dashboard.php#history">Play History</a></li>
                            </ul>
                        </li>

                    <?php } else { ?>
                        <!-- MANAGER: dashboard with quick links to its sections -->
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle <?php echo nav_active('dashboard', $activePage); ?>" href="#"
                               role="button" data-bs-toggle="dropdown" aria-expanded="false">Manager Dashboard</a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="<?php echo $base; ?>manager/dashboard.php">Dashboard Home</a></li>
                                <li><a class="dropdown-item" href="<?php echo $base; ?>manager/dashboard.php#courts">Manage Courts</a></li>
                                <li><a class="dropdown-item" href="<?php echo $base; ?>manager/dashboard.php#openplays">Manage Open Plays</a></li>
                            </ul>
                        </li>
                    <?php } ?>

                    <?php if (is_logged_in()) { ?>
                        <!-- Logged in (both roles): Profile + Log Out -->
                        <li class="nav-item">
                            <a class="nav-link <?php echo nav_active('profile', $activePage); ?>" href="<?php echo $base; ?>profile.php">
                                <?php if (!empty($_SESSION['avatar_path'])) { ?>
                                    <img src="<?php echo $base . htmlspecialchars($_SESSION['avatar_path']); ?>" alt="" width="28" height="28" class="rounded-circle me-1">
                                <?php } ?>
                                Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="<?php echo $base; ?>logout.php">Log Out</a>
                        </li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1">
    <div class="container mt-3 d-print-none">
        <?php show_flash(); ?>
    </div>
