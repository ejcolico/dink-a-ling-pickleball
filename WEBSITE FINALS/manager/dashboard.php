<?php
// MANAGER DASHBOARD – everything a venue manager needs, on one page:
//   #venue      edit the venue details + CHANGE VENUE PHOTO
//   #courts     MANAGE COURTS: add / edit / Active-Inactive, plus upcoming player bookings
//   #blocks     block out unavailable hours (maintenance, holidays)
//   #openplays  MANAGE OPEN PLAYS: create / edit / delete, plus each session's roster
//
// A manager can own more than one venue, so ?venue_id= picks which venue we're managing.
// Every form posts back here with an "action" and the venue_id, then redirects (post/redirect/get).
$base = '../';
require_once '../includes/auth.php';
require_role('manager', $base);
include '../config/db.php';

$manager_id = $_SESSION['user_id'];
$today = date('Y-m-d');


// Is this a real YYYY-MM-DD date?
function is_valid_date($date) {
    $check = DateTime::createFromFormat('Y-m-d', $date);
    return $check && $check->format('Y-m-d') == $date;
}

// Is this a real HH:MM time (what <input type="time"> sends)?
function is_valid_time($time) {
    $check = DateTime::createFromFormat('H:i', $time);
    return $check && $check->format('H:i') == $time;
}

// Show the error list inside the section whose form had the problem
function show_errors($section, $errorSection, $errors) {
    if ($section == $errorSection && count($errors) > 0) {
        echo '<div class="alert alert-danger"><ul class="mb-0">';
        foreach ($errors as $err) {
            echo '<li>' . htmlspecialchars($err) . '</li>';
        }
        echo '</ul></div>';
    }
}


// 1. MY VENUES (venues.manager_id = me), saved by venue_id
$myVenues = [];
$sql = "SELECT venue_id, venue_name, location, description, venue_photo FROM venues WHERE manager_id = ? ORDER BY venue_id";
$result = sqlsrv_query($connect, $sql, [$manager_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $myVenues[$row['venue_id']] = $row;
}

if (count($myVenues) == 0) {
    $pageTitle = 'Manager Dashboard';
    $activePage = 'dashboard';
    include '../includes/header.php';
    echo '<section class="container py-4"><div class="alert alert-warning">You don\'t have a venue yet.</div></section>';
    include '../includes/footer.php';
    exit;
}

// 2. WHICH VENUE? From the form or the URL. It must be one of MY venues.
$venue_id = (int) ($_POST['venue_id'] ?? $_GET['venue_id'] ?? 0);
if (!isset($myVenues[$venue_id])) {
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        set_flash('danger', 'You can only manage your own venues.');
        header("Location: dashboard.php");
        exit;
    }
    $venue_id = array_key_first($myVenues);      // default: my first venue
}
$venue = $myVenues[$venue_id];
$self = 'dashboard.php?venue_id=' . $venue_id;   // this page, for links and redirects


// Values shown in each form (empty = "add new"; filled in when editing or after an error)
$venueForm = $venue;
$courtForm = ['court_id' => 0, 'court_name' => '', 'hourly_rate' => '', 'status' => 'Active'];
$blockForm = ['court_id' => 0, 'block_date' => $today, 'start_hour' => OPEN_HOUR, 'end_hour' => OPEN_HOUR + 1, 'reason' => ''];
$playForm = ['open_play_id' => 0, 'title' => '', 'session_date' => '', 'start_time' => '', 'end_time' => '',
             'skill_level' => 'All Levels', 'court_count' => 1, 'max_slots' => 8, 'price_per_slot' => '', 'status' => 'Open'];

$errors = [];
$errorSection = '';     // which section shows the error alert (venue, courts, blocks, openplays)


// 3. HANDLE THE FORMS
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    // ---------- 3a. Save venue details + change venue photo ----------
    if ($action == 'save_venue') {
        $venueForm['venue_name'] = trim($_POST['venue_name'] ?? '');
        $venueForm['location'] = trim($_POST['location'] ?? '');
        $venueForm['description'] = trim($_POST['description'] ?? '');

        if ($venueForm['venue_name'] == '' || strlen($venueForm['venue_name']) > 100) {
            $errors[] = 'Please enter the venue name (up to 100 characters).';
        }
        if ($venueForm['location'] == '' || strlen($venueForm['location']) > 150) {
            $errors[] = 'Please enter the location (up to 150 characters).';
        }
        if (strlen($venueForm['description']) > 500) {
            $errors[] = 'The description can only be up to 500 characters.';
        }

        // New photo is optional – if none is chosen we keep the old one
        $new_photo = '';
        if (count($errors) == 0) {
            $upload = upload_image('venue_photo', 'venue');
            if ($upload['error'] != '') {
                $errors[] = $upload['error'];
            } else {
                $new_photo = $upload['path'];
            }
        }

        if (count($errors) == 0) {
            $photo = ($new_photo != '') ? $new_photo : $venue['venue_photo'];

            // "AND manager_id = ?" makes sure I can only update MY venue
            $sql = "UPDATE venues SET venue_name = ?, location = ?, description = ?, venue_photo = ?
                    WHERE venue_id = ? AND manager_id = ?";
            $params = [$venueForm['venue_name'], $venueForm['location'], $venueForm['description'], $photo, $venue_id, $manager_id];
            $result = sqlsrv_query($connect, $sql, $params);
            if ($result === false) {
                delete_upload($new_photo);
                die(print_r(sqlsrv_errors(), true));
            }

            // The old photo file isn't needed anymore (delete_upload never touches assets/img/)
            if ($new_photo != '') {
                delete_upload($venue['venue_photo']);
            }
            set_flash('success', 'Venue details saved.');
            header("Location: " . $self . "#venue");
            exit;
        }
        $errorSection = 'venue';
    }

    // ---------- 3b. Add or edit a court ----------
    if ($action == 'save_court') {
        $courtForm['court_id'] = (int) ($_POST['court_id'] ?? 0);
        $courtForm['court_name'] = trim($_POST['court_name'] ?? '');
        $courtForm['hourly_rate'] = trim($_POST['hourly_rate'] ?? '');
        $courtForm['status'] = $_POST['status'] ?? '';

        if ($courtForm['court_name'] == '' || strlen($courtForm['court_name']) > 100) {
            $errors[] = 'Please enter the court name (up to 100 characters).';
        }
        if (!is_numeric($courtForm['hourly_rate']) || $courtForm['hourly_rate'] < 0 || $courtForm['hourly_rate'] > 99999) {
            $errors[] = 'Please enter an hourly rate between ₱0 and ₱99,999.';
        }
        if (!in_array($courtForm['status'], ['Active', 'Inactive'])) {
            $errors[] = 'Please choose Active or Inactive.';
        }

        if (count($errors) == 0) {
            if ($courtForm['court_id'] > 0) {
                // Edit – "AND venue_id = ?" so I can only edit courts of MY venue
                $sql = "UPDATE courts SET court_name = ?, hourly_rate = ?, status = ? WHERE court_id = ? AND venue_id = ?";
                $params = [$courtForm['court_name'], $courtForm['hourly_rate'], $courtForm['status'], $courtForm['court_id'], $venue_id];
                $message = 'Court updated.';
            } else {
                $sql = "INSERT INTO courts (venue_id, court_name, hourly_rate, status) VALUES (?, ?, ?, ?)";
                $params = [$venue_id, $courtForm['court_name'], $courtForm['hourly_rate'], $courtForm['status']];
                $message = 'Court added.';
            }
            $result = sqlsrv_query($connect, $sql, $params);
            if ($result === false) {
                die(print_r(sqlsrv_errors(), true));
            }
            set_flash('success', $message);
            header("Location: " . $self . "#courts");
            exit;
        }
        $errorSection = 'courts';
    }

    // ---------- 3c. Switch a court between Active and Inactive ----------
    if ($action == 'toggle_court') {
        $court_id = (int) ($_POST['court_id'] ?? 0);
        // CASE flips the value: Active -> Inactive, Inactive -> Active
        $sql = "UPDATE courts SET status = CASE WHEN status = 'Active' THEN 'Inactive' ELSE 'Active' END
                WHERE court_id = ? AND venue_id = ?";
        $result = sqlsrv_query($connect, $sql, [$court_id, $venue_id]);
        if ($result === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        set_flash('success', 'Court status changed.');
        header("Location: " . $self . "#courts");
        exit;
    }

    // ---------- 3d. Block out hours on a court ----------
    if ($action == 'add_block') {
        $blockForm['court_id'] = (int) ($_POST['court_id'] ?? 0);
        $blockForm['block_date'] = $_POST['block_date'] ?? '';
        $blockForm['start_hour'] = (int) ($_POST['start_hour'] ?? 0);
        $blockForm['end_hour'] = (int) ($_POST['end_hour'] ?? 0);
        $blockForm['reason'] = trim($_POST['reason'] ?? '');

        // The court must belong to this venue
        $result = sqlsrv_query($connect, "SELECT COUNT(*) AS found FROM courts WHERE court_id = ? AND venue_id = ?",
                               [$blockForm['court_id'], $venue_id]);
        $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
        if ($row['found'] == 0) {
            $errors[] = 'Please choose one of your courts.';
        }
        if (!is_valid_date($blockForm['block_date']) || $blockForm['block_date'] < $today) {
            $errors[] = 'Please choose today or a future date.';
        }
        if ($blockForm['start_hour'] < OPEN_HOUR || $blockForm['end_hour'] > CLOSE_HOUR || $blockForm['end_hour'] <= $blockForm['start_hour']) {
            $errors[] = 'The end time must be after the start time.';
        }
        if ($blockForm['reason'] == '' || strlen($blockForm['reason']) > 150) {
            $errors[] = 'Please enter a reason (up to 150 characters).';
        }

        $start_time = sprintf('%02d:00', $blockForm['start_hour']);
        $end_time = sprintf('%02d:00', $blockForm['end_hour']);

        // Don't block hours a player already paid for (same overlap rule as the booking page)
        if (count($errors) == 0) {
            $sql = "SELECT COUNT(*) AS clashes FROM court_bookings
                    WHERE court_id = ? AND booking_date = ? AND booking_status = 'Confirmed'
                      AND start_time < ? AND end_time > ?";
            $result = sqlsrv_query($connect, $sql, [$blockForm['court_id'], $blockForm['block_date'], $end_time, $start_time]);
            $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
            if ($row['clashes'] > 0) {
                $errors[] = 'A player already booked part of that time. Please choose other hours.';
            }
        }

        if (count($errors) == 0) {
            $sql = "INSERT INTO blocked_slots (court_id, block_date, start_time, end_time, reason) VALUES (?, ?, ?, ?, ?)";
            $params = [$blockForm['court_id'], $blockForm['block_date'], $start_time, $end_time, $blockForm['reason']];
            $result = sqlsrv_query($connect, $sql, $params);
            if ($result === false) {
                die(print_r(sqlsrv_errors(), true));
            }
            set_flash('success', 'Hours blocked. Players will see them as BLOCKED.');
            header("Location: " . $self . "#blocks");
            exit;
        }
        $errorSection = 'blocks';
    }

    // ---------- 3e. Remove a blocked time ----------
    if ($action == 'delete_block') {
        $block_id = (int) ($_POST['block_id'] ?? 0);
        // The subquery limits the delete to blocks on MY venue's courts
        $sql = "DELETE FROM blocked_slots
                WHERE block_id = ? AND court_id IN (SELECT court_id FROM courts WHERE venue_id = ?)";
        $result = sqlsrv_query($connect, $sql, [$block_id, $venue_id]);
        if ($result === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        set_flash('success', 'Blocked time removed. Those hours are open again.');
        header("Location: " . $self . "#blocks");
        exit;
    }

    // ---------- 3f. Create or edit an open play ----------
    if ($action == 'save_play') {
        $playForm['open_play_id'] = (int) ($_POST['open_play_id'] ?? 0);
        $playForm['title'] = trim($_POST['title'] ?? '');
        $playForm['session_date'] = $_POST['session_date'] ?? '';
        $playForm['start_time'] = $_POST['start_time'] ?? '';
        $playForm['end_time'] = $_POST['end_time'] ?? '';
        $playForm['skill_level'] = $_POST['skill_level'] ?? '';
        $playForm['court_count'] = (int) ($_POST['court_count'] ?? 0);
        $playForm['max_slots'] = (int) ($_POST['max_slots'] ?? 0);
        $playForm['price_per_slot'] = trim($_POST['price_per_slot'] ?? '');
        $playForm['status'] = $_POST['status'] ?? '';

        if ($playForm['title'] == '' || strlen($playForm['title']) > 100) {
            $errors[] = 'Please enter a title (up to 100 characters).';
        }
        if (!is_valid_date($playForm['session_date']) || $playForm['session_date'] < $today) {
            $errors[] = 'Please choose today or a future date.';
        }
        if (!is_valid_time($playForm['start_time']) || !is_valid_time($playForm['end_time'])
            || $playForm['end_time'] <= $playForm['start_time']) {
            $errors[] = 'Please enter a start and end time, with the end after the start.';
        }
        if (!in_array($playForm['skill_level'], ['All Levels', 'Beginner', 'Intermediate', 'Advanced'])) {
            $errors[] = 'Please choose a skill level.';
        }
        if ($playForm['max_slots'] < 1 || $playForm['max_slots'] > 100) {
            $errors[] = 'Max slots must be between 1 and 100.';
        }
        if (!is_numeric($playForm['price_per_slot']) || $playForm['price_per_slot'] < 0 || $playForm['price_per_slot'] > 99999) {
            $errors[] = 'Please enter a price per slot between ₱0 and ₱99,999.';
        }
        if (!in_array($playForm['status'], ['Open', 'Cancelled'])) {
            $errors[] = 'Please choose Open or Cancelled.';
        }

        // Courts used can't be more than the venue's active courts
        $result = sqlsrv_query($connect, "SELECT COUNT(*) AS active FROM courts WHERE venue_id = ? AND status = 'Active'", [$venue_id]);
        $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
        if ($playForm['court_count'] < 1 || $playForm['court_count'] > $row['active']) {
            $errors[] = 'Courts used must be between 1 and ' . $row['active'] . ' (your active courts).';
        }

        // When editing: the session must be mine, and max slots can't drop below the slots already taken
        if ($playForm['open_play_id'] > 0 && count($errors) == 0) {
            $sql = "SELECT op.open_play_id, ISNULL(SUM(r.slots_reserved), 0) AS taken
                    FROM open_plays op
                    LEFT JOIN open_play_registrations r ON r.open_play_id = op.open_play_id
                    WHERE op.open_play_id = ? AND op.venue_id = ?
                    GROUP BY op.open_play_id";
            $result = sqlsrv_query($connect, $sql, [$playForm['open_play_id'], $venue_id]);
            $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
            if (!$row) {
                $errors[] = 'That open play was not found.';
            } elseif ($playForm['max_slots'] < $row['taken']) {
                $errors[] = $row['taken'] . ' slots are already taken, so max slots can\'t be lower than that.';
            }
        }

        if (count($errors) == 0) {
            if ($playForm['open_play_id'] > 0) {
                $sql = "UPDATE open_plays SET title = ?, session_date = ?, start_time = ?, end_time = ?, skill_level = ?,
                               court_count = ?, max_slots = ?, price_per_slot = ?, status = ?
                        WHERE open_play_id = ? AND venue_id = ?";
                $params = [$playForm['title'], $playForm['session_date'], $playForm['start_time'], $playForm['end_time'],
                           $playForm['skill_level'], $playForm['court_count'], $playForm['max_slots'], $playForm['price_per_slot'],
                           $playForm['status'], $playForm['open_play_id'], $venue_id];
                $message = 'Open play updated.';
            } else {
                // Linked to the venue only (3NF) – the manager comes from venues.manager_id
                $sql = "INSERT INTO open_plays (venue_id, title, session_date, start_time, end_time, skill_level,
                                                court_count, max_slots, price_per_slot, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $params = [$venue_id, $playForm['title'], $playForm['session_date'], $playForm['start_time'], $playForm['end_time'],
                           $playForm['skill_level'], $playForm['court_count'], $playForm['max_slots'], $playForm['price_per_slot'],
                           $playForm['status']];
                $message = 'Open play created.';
            }
            $result = sqlsrv_query($connect, $sql, $params);
            if ($result === false) {
                die(print_r(sqlsrv_errors(), true));
            }
            set_flash('success', $message);
            header("Location: " . $self . "#openplays");
            exit;
        }
        $errorSection = 'openplays';
    }

    // ---------- 3g. Delete an open play ----------
    if ($action == 'delete_play') {
        $open_play_id = (int) ($_POST['open_play_id'] ?? 0);
        // ON DELETE CASCADE also deletes this session's registrations
        $sql = "DELETE FROM open_plays WHERE open_play_id = ? AND venue_id = ?";
        $result = sqlsrv_query($connect, $sql, [$open_play_id, $venue_id]);
        if ($result === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        set_flash('success', 'Open play deleted.');
        header("Location: " . $self . "#openplays");
        exit;
    }
}


// 4. EDIT LINKS (GET): fill the court or open play form with the saved values
if (isset($_GET['edit_court']) && $errorSection == '') {
    $sql = "SELECT court_id, court_name, hourly_rate, status FROM courts WHERE court_id = ? AND venue_id = ?";
    $result = sqlsrv_query($connect, $sql, [(int) $_GET['edit_court'], $venue_id]);
    $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
    if ($row) {
        $courtForm = $row;
        $courtForm['hourly_rate'] = (float) $row['hourly_rate'];
    }
}
if (isset($_GET['edit_play']) && $errorSection == '') {
    $sql = "SELECT open_play_id, title, session_date, start_time, end_time, skill_level, court_count, max_slots, price_per_slot, status
            FROM open_plays WHERE open_play_id = ? AND venue_id = ?";
    $result = sqlsrv_query($connect, $sql, [(int) $_GET['edit_play'], $venue_id]);
    $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
    if ($row) {
        // DATE/TIME come back as DateTime objects – turn them into the text the inputs expect
        $playForm = $row;
        $playForm['session_date'] = $row['session_date']->format('Y-m-d');
        $playForm['start_time'] = $row['start_time']->format('H:i');
        $playForm['end_time'] = $row['end_time']->format('H:i');
        $playForm['price_per_slot'] = (float) $row['price_per_slot'];
    }
}


// 5. LOAD THE DATA FOR EACH SECTION

// Courts of this venue
$courts = [];
$result = sqlsrv_query($connect, "SELECT court_id, court_name, hourly_rate, status FROM courts WHERE venue_id = ? ORDER BY court_name", [$venue_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $courts[] = $row;
}

// Upcoming confirmed player bookings on this venue's courts (JOIN courts + users)
$sql = "SELECT b.receipt_ref, b.booking_date, b.start_time, b.end_time, b.total_amount, c.court_name, u.full_name
        FROM court_bookings b
        JOIN courts c ON c.court_id = b.court_id
        JOIN users u ON u.user_id = b.player_id
        WHERE c.venue_id = ? AND b.booking_status = 'Confirmed'
          AND (b.booking_date > CAST(GETDATE() AS DATE)
               OR (b.booking_date = CAST(GETDATE() AS DATE) AND b.end_time > CAST(GETDATE() AS TIME)))
        ORDER BY b.booking_date, b.start_time";
$result = sqlsrv_query($connect, $sql, [$venue_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$bookings = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $bookings[] = $row;
}

// Blocked times from today on
$sql = "SELECT b.block_id, b.block_date, b.start_time, b.end_time, b.reason, c.court_name
        FROM blocked_slots b
        JOIN courts c ON c.court_id = b.court_id
        WHERE c.venue_id = ? AND b.block_date >= CAST(GETDATE() AS DATE)
        ORDER BY b.block_date, b.start_time";
$result = sqlsrv_query($connect, $sql, [$venue_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$blocks = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $blocks[] = $row;
}

// Open plays with slots taken (LEFT JOIN so sessions with no players still show)
$sql = "SELECT op.open_play_id, op.title, op.session_date, op.start_time, op.end_time, op.skill_level,
               op.court_count, op.max_slots, op.price_per_slot, op.status,
               ISNULL(SUM(r.slots_reserved), 0) AS taken
        FROM open_plays op
        LEFT JOIN open_play_registrations r ON r.open_play_id = op.open_play_id
        WHERE op.venue_id = ?
        GROUP BY op.open_play_id, op.title, op.session_date, op.start_time, op.end_time, op.skill_level,
                 op.court_count, op.max_slots, op.price_per_slot, op.status
        ORDER BY op.session_date DESC, op.start_time DESC";
$result = sqlsrv_query($connect, $sql, [$venue_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$openPlays = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $openPlays[] = $row;
}

// Rosters of ALL this venue's sessions in one query, grouped by session in PHP
$sql = "SELECT r.open_play_id, u.full_name, u.skill_level, r.slots_reserved, r.receipt_ref
        FROM open_play_registrations r
        JOIN users u ON u.user_id = r.player_id
        JOIN open_plays op ON op.open_play_id = r.open_play_id
        WHERE op.venue_id = ?
        ORDER BY r.joined_at";
$result = sqlsrv_query($connect, $sql, [$venue_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$rosters = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $rosters[$row['open_play_id']][] = $row;
}

$firstName = explode(' ', $_SESSION['full_name'])[0];
$now = date('Y-m-d H:i');

$pageTitle = 'Manager Dashboard';
$activePage = 'dashboard';
include '../includes/header.php';
?>

<!-- ========== GREETING CARD ========== -->
<section class="container py-3">
    <div class="card shadow-sm bg-peach p-4">
        <h1 class="h2 brand-logo mb-1">HELLO, <?php echo htmlspecialchars(strtoupper($firstName)); ?>!</h1>
        <p class="mb-3">Managing: <strong><?php echo htmlspecialchars($venue['venue_name']); ?></strong>
            &middot; <?php echo htmlspecialchars($venue['location']); ?></p>

        <?php if (count($myVenues) > 1) { ?>
            <!-- Switch venue (only shown when I manage more than one) -->
            <ul class="nav nav-pills mb-3">
                <?php foreach ($myVenues as $id => $v) { ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($id == $venue_id) ? 'active' : 'text-dark'; ?>" href="dashboard.php?venue_id=<?php echo $id; ?>">
                            <?php echo htmlspecialchars($v['venue_name']); ?>
                        </a>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>

        <!-- Quick links -->
        <div class="d-flex flex-wrap gap-2">
            <a href="../profile.php" class="btn btn-outline-dark btn-sm">Edit Profile</a>
            <a href="#venue" class="btn btn-coral btn-sm">Change Venue Photo</a>
            <a href="#courts" class="btn btn-coral btn-sm">Manage Courts</a>
            <a href="#blocks" class="btn btn-outline-dark btn-sm">Block Hours</a>
            <a href="#openplays" class="btn btn-coral btn-sm">Manage Open Plays</a>
            <a href="../courts.php?venue_id=<?php echo $venue_id; ?>" class="btn btn-outline-dark btn-sm">View Public Page</a>
        </div>
    </div>
</section>

<!-- ========== VENUE DETAILS + CHANGE VENUE PHOTO ==========
     Each section has pt-5 so the sticky navbar doesn't cover its title after a # jump. -->
<section id="venue" class="container pt-5">
    <div class="card shadow-sm p-4">
        <h2 class="h4 fw-bold text-uppercase mb-3">Venue Details &amp; Change Venue Photo</h2>
        <?php show_errors('venue', $errorSection, $errors); ?>

        <div class="row g-4">
            <div class="col-12 col-md-4">
                <p class="small text-muted mb-1">Current photo</p>
                <?php echo venue_photo_tag($venue['venue_photo'], $venue['venue_name'], $base, 'img-fluid rounded'); ?>            </div>
            <div class="col-12 col-md-8">
                <!-- enctype is needed so this form can upload the photo -->
                <form action="<?php echo $self; ?>#venue" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="save_venue">
                    <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                    <fieldset class="border border-sky rounded-3 p-3 mb-3">
                        <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">Venue</legend>
                        <div class="row">
                            <div class="col-12 col-md-6 mb-3">
                                <label for="venue_name" class="form-label">Venue Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="venue_name" name="venue_name" maxlength="100"
                                       value="<?php echo htmlspecialchars($venueForm['venue_name']); ?>" required>
                            </div>
                            <div class="col-12 col-md-6 mb-3">
                                <label for="location" class="form-label">Location <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="location" name="location" maxlength="150"
                                       value="<?php echo htmlspecialchars($venueForm['location']); ?>" required>
                            </div>
                            <div class="col-12 mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="3" maxlength="500"><?php echo htmlspecialchars($venueForm['description'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-12 mb-3">
                                <label for="venue_photo" class="form-label">New Venue Photo</label>
                                <input type="file" class="form-control" id="venue_photo" name="venue_photo" accept=".jpg, .jpeg, .png">
                                <div class="form-text">JPG, JPEG or PNG, up to 2 MB. Leave empty to keep the current photo.</div>
                            </div>
                        </div>
                    </fieldset>
                    <button type="submit" class="btn btn-sky px-4">Save Venue</button>
                </form>
            </div>
        </div>
    </div>
</section>

<!-- ========== MANAGE COURTS ========== -->
<section id="courts" class="container pt-5">
    <div class="card shadow-sm p-4">
        <h2 class="h4 fw-bold text-uppercase mb-3">Manage Courts</h2>
        <?php show_errors('courts', $errorSection, $errors); ?>

        <div class="row g-4">
            <!-- Court list -->
            <div class="col-12 col-lg-7">
                <?php if (count($courts) == 0) { ?>
                    <p class="text-muted">No courts yet. Add your first court.</p>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Court</th>
                                    <th>Rate</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($courts as $c) { ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($c['court_name']); ?></td>
                                        <td><?php echo peso($c['hourly_rate']); ?> / hr</td>
                                        <td><span class="badge <?php echo ($c['status'] == 'Active') ? 'text-bg-sky' : 'bg-secondary'; ?>"><?php echo $c['status']; ?></span></td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?php echo $self; ?>&edit_court=<?php echo $c['court_id']; ?>#courts" class="btn btn-sm btn-outline-dark">Edit</a>
                                            <form action="<?php echo $self; ?>#courts" method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="toggle_court">
                                                <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                                                <input type="hidden" name="court_id" value="<?php echo $c['court_id']; ?>">
                                                <button type="submit" class="btn btn-sm <?php echo ($c['status'] == 'Active') ? 'btn-outline-secondary' : 'btn-outline-sky'; ?>">
                                                    <?php echo ($c['status'] == 'Active') ? 'Set Inactive' : 'Set Active'; ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>

            <!-- Add / edit court form -->
            <div class="col-12 col-lg-5">
                <form action="<?php echo $self; ?>#courts" method="POST">
                    <input type="hidden" name="action" value="save_court">
                    <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                    <input type="hidden" name="court_id" value="<?php echo $courtForm['court_id']; ?>">
                    <fieldset class="border border-sky rounded-3 p-3 mb-3">
                        <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">
                            <?php echo ($courtForm['court_id'] > 0) ? 'Edit Court' : 'Add a Court'; ?>
                        </legend>
                        <div class="mb-3">
                            <label for="court_name" class="form-label">Court Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="court_name" name="court_name" maxlength="100"
                                   value="<?php echo htmlspecialchars($courtForm['court_name']); ?>" placeholder="e.g. Court 3" required>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label for="hourly_rate" class="form-label">Rate (₱ / hour) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="hourly_rate" name="hourly_rate" min="0" max="99999" step="0.01"
                                       value="<?php echo htmlspecialchars($courtForm['hourly_rate']); ?>" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label for="court_status" class="form-label">Status</label>
                                <select class="form-select" id="court_status" name="status">
                                    <option value="Active" <?php if ($courtForm['status'] == 'Active') echo 'selected'; ?>>Active</option>
                                    <option value="Inactive" <?php if ($courtForm['status'] == 'Inactive') echo 'selected'; ?>>Inactive</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                    <button type="submit" class="btn btn-sky"><?php echo ($courtForm['court_id'] > 0) ? 'Save Changes' : 'Add Court'; ?></button>
                    <?php if ($courtForm['court_id'] > 0) { ?>
                        <a href="<?php echo $self; ?>#courts" class="btn btn-outline-secondary">Cancel</a>
                    <?php } ?>
                </form>
            </div>
        </div>

        <!-- Upcoming player bookings for this venue -->
        <h3 class="h5 fw-bold mt-4 mb-3">Upcoming Player Bookings</h3>
        <?php if (count($bookings) == 0) { ?>
            <p class="text-muted mb-0">No upcoming bookings yet.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Court</th>
                            <th>Player</th>
                            <th>Total</th>
                            <th>Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $b) { ?>
                            <tr>
                                <td><span class="badge text-bg-cream"><?php echo $b['booking_date']->format('D, M j'); ?></span></td>
                                <td><?php echo $b['start_time']->format('g:i A'); ?> – <?php echo $b['end_time']->format('g:i A'); ?></td>
                                <td><?php echo htmlspecialchars($b['court_name']); ?></td>
                                <td><?php echo htmlspecialchars($b['full_name']); ?></td>
                                <td><?php echo peso($b['total_amount']); ?></td>
                                <td class="small font-monospace"><?php echo htmlspecialchars($b['receipt_ref']); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</section>

<!-- ========== BLOCK OUT HOURS ========== -->
<section id="blocks" class="container pt-5">
    <div class="card shadow-sm p-4">
        <h2 class="h4 fw-bold text-uppercase mb-3">Block Out Unavailable Hours</h2>
        <?php show_errors('blocks', $errorSection, $errors); ?>

        <div class="row g-4">
            <!-- Block form -->
            <div class="col-12 col-lg-5">
                <form action="<?php echo $self; ?>#blocks" method="POST">
                    <input type="hidden" name="action" value="add_block">
                    <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                    <fieldset class="border border-sky rounded-3 p-3 mb-3">
                        <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">New Block</legend>
                        <div class="mb-3">
                            <label for="block_court" class="form-label">Court <span class="text-danger">*</span></label>
                            <select class="form-select" id="block_court" name="court_id" required>
                                <option value="">Choose a court</option>
                                <?php foreach ($courts as $c) { ?>
                                    <option value="<?php echo $c['court_id']; ?>" <?php if ($c['court_id'] == $blockForm['court_id']) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($c['court_name']); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="block_date" class="form-label">Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="block_date" name="block_date" min="<?php echo $today; ?>"
                                   value="<?php echo htmlspecialchars($blockForm['block_date']); ?>" required>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label for="start_hour" class="form-label">From</label>
                                <select class="form-select" id="start_hour" name="start_hour">
                                    <?php for ($h = OPEN_HOUR; $h < CLOSE_HOUR; $h++) { ?>
                                        <option value="<?php echo $h; ?>" <?php if ($h == $blockForm['start_hour']) echo 'selected'; ?>><?php echo hour_label($h); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="col-6 mb-3">
                                <label for="end_hour" class="form-label">To</label>
                                <select class="form-select" id="end_hour" name="end_hour">
                                    <?php for ($h = OPEN_HOUR + 1; $h <= CLOSE_HOUR; $h++) { ?>
                                        <option value="<?php echo $h; ?>" <?php if ($h == $blockForm['end_hour']) echo 'selected'; ?>><?php echo hour_label($h); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="reason" class="form-label">Reason <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="reason" name="reason" maxlength="150"
                                   value="<?php echo htmlspecialchars($blockForm['reason']); ?>" placeholder="e.g. Maintenance, Holiday" required>
                        </div>
                    </fieldset>
                    <button type="submit" class="btn btn-dark">Block Hours</button>
                </form>
            </div>

            <!-- Current blocks -->
            <div class="col-12 col-lg-7">
                <?php if (count($blocks) == 0) { ?>
                    <p class="text-muted">No blocked hours coming up.</p>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Court</th>
                                    <th>Reason</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($blocks as $bl) { ?>
                                    <tr>
                                        <td><?php echo $bl['block_date']->format('M j, Y'); ?></td>
                                        <td class="text-nowrap"><?php echo $bl['start_time']->format('g:i A'); ?> – <?php echo $bl['end_time']->format('g:i A'); ?></td>
                                        <td><?php echo htmlspecialchars($bl['court_name']); ?></td>
                                        <td><?php echo htmlspecialchars($bl['reason']); ?></td>
                                        <td class="text-end">
                                            <!-- Bootstrap collapse opens an "Are you sure?" box (no custom JavaScript) -->
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse"
                                                    data-bs-target="#delBlock<?php echo $bl['block_id']; ?>">Delete</button>
                                            <div class="collapse mt-2" id="delBlock<?php echo $bl['block_id']; ?>">
                                                <form action="<?php echo $self; ?>#blocks" method="POST">
                                                    <input type="hidden" name="action" value="delete_block">
                                                    <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                                                    <input type="hidden" name="block_id" value="<?php echo $bl['block_id']; ?>">
                                                    <span class="small d-block mb-1">Open these hours again?</span>
                                                    <button type="submit" class="btn btn-sm btn-danger">Yes, delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</section>

<!-- ========== MANAGE OPEN PLAYS ========== -->
<section id="openplays" class="container pt-5">
    <div class="card shadow-sm p-4">
        <h2 class="h4 fw-bold text-uppercase mb-3">Manage Open Plays</h2>
        <?php show_errors('openplays', $errorSection, $errors); ?>

        <!-- Create / edit form -->
        <form action="<?php echo $self; ?>#openplays" method="POST">
            <input type="hidden" name="action" value="save_play">
            <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
            <input type="hidden" name="open_play_id" value="<?php echo $playForm['open_play_id']; ?>">
            <fieldset class="border border-sky rounded-3 p-3 mb-3">
                <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">
                    <?php echo ($playForm['open_play_id'] > 0) ? 'Edit Open Play' : 'Create an Open Play'; ?>
                </legend>
                <div class="row">
                    <div class="col-12 col-md-6 mb-3">
                        <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="title" name="title" maxlength="100"
                               value="<?php echo htmlspecialchars($playForm['title']); ?>" placeholder="e.g. Saturday Morning Open Play" required>
                    </div>
                    <div class="col-6 col-md-3 mb-3">
                        <label for="skill_level" class="form-label">Skill Level</label>
                        <select class="form-select" id="skill_level" name="skill_level">
                            <?php foreach (['All Levels', 'Beginner', 'Intermediate', 'Advanced'] as $level) { ?>
                                <option value="<?php echo $level; ?>" <?php if ($level == $playForm['skill_level']) echo 'selected'; ?>><?php echo $level; ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 mb-3">
                        <label for="play_status" class="form-label">Status</label>
                        <select class="form-select" id="play_status" name="status">
                            <option value="Open" <?php if ($playForm['status'] == 'Open') echo 'selected'; ?>>Open</option>
                            <option value="Cancelled" <?php if ($playForm['status'] == 'Cancelled') echo 'selected'; ?>>Cancelled</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 mb-3">
                        <label for="session_date" class="form-label">Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="session_date" name="session_date" min="<?php echo $today; ?>"
                               value="<?php echo htmlspecialchars($playForm['session_date']); ?>" required>
                    </div>
                    <div class="col-6 col-md-4 mb-3">
                        <label for="start_time" class="form-label">Start <span class="text-danger">*</span></label>
                        <input type="time" class="form-control" id="start_time" name="start_time"
                               value="<?php echo htmlspecialchars($playForm['start_time']); ?>" required>
                    </div>
                    <div class="col-6 col-md-4 mb-3">
                        <label for="end_time" class="form-label">End <span class="text-danger">*</span></label>
                        <input type="time" class="form-control" id="end_time" name="end_time"
                               value="<?php echo htmlspecialchars($playForm['end_time']); ?>" required>
                    </div>
                    <div class="col-4 mb-3">
                        <label for="court_count" class="form-label">Courts Used</label>
                        <input type="number" class="form-control" id="court_count" name="court_count" min="1" max="20"
                               value="<?php echo (int) $playForm['court_count']; ?>" required>
                    </div>
                    <div class="col-4 mb-3">
                        <label for="max_slots" class="form-label">Max Slots</label>
                        <input type="number" class="form-control" id="max_slots" name="max_slots" min="1" max="100"
                               value="<?php echo (int) $playForm['max_slots']; ?>" required>
                    </div>
                    <div class="col-4 mb-3">
                        <label for="price_per_slot" class="form-label">₱ per Slot</label>
                        <input type="number" class="form-control" id="price_per_slot" name="price_per_slot" min="0" max="99999" step="0.01"
                               value="<?php echo htmlspecialchars($playForm['price_per_slot']); ?>" required>
                    </div>
                </div>
            </fieldset>
            <button type="submit" class="btn btn-sky"><?php echo ($playForm['open_play_id'] > 0) ? 'Save Changes' : 'Create Open Play'; ?></button>
            <?php if ($playForm['open_play_id'] > 0) { ?>
                <a href="<?php echo $self; ?>#openplays" class="btn btn-outline-secondary">Cancel</a>
            <?php } ?>
        </form>

        <!-- Sessions + rosters -->
        <h3 class="h5 fw-bold mt-4 mb-3">Your Sessions</h3>
        <?php if (count($openPlays) == 0) { ?>
            <p class="text-muted mb-0">No open plays yet.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Session</th>
                            <th>Date &amp; Time</th>
                            <th>Slots</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($openPlays as $p) { ?>
                            <?php
                            $id = $p['open_play_id'];
                            $roster = $rosters[$id] ?? [];
                            $ended = ($p['session_date']->format('Y-m-d') . ' ' . $p['end_time']->format('H:i') <= $now);
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($p['title']); ?></strong><br>
                                    <span class="badge <?php echo skill_badge_class($p['skill_level']); ?>"><?php echo htmlspecialchars($p['skill_level']); ?></span>
                                    <span class="small text-muted"><?php echo $p['court_count']; ?> court<?php echo ($p['court_count'] > 1) ? 's' : ''; ?></span>
                                </td>
                                <td>
                                    <span class="badge text-bg-cream"><?php echo $p['session_date']->format('D, M j, Y'); ?></span><br>
                                    <span class="small"><?php echo $p['start_time']->format('g:i A'); ?> – <?php echo $p['end_time']->format('g:i A'); ?></span>
                                </td>
                                <td><?php echo $p['taken']; ?> / <?php echo $p['max_slots']; ?></td>
                                <td><?php echo peso($p['price_per_slot']); ?></td>
                                <td>
                                    <?php if ($p['status'] == 'Cancelled') { ?>
                                        <span class="badge text-bg-coral">Cancelled</span>
                                    <?php } elseif ($ended) { ?>
                                        <span class="badge bg-secondary">Done</span>
                                    <?php } else { ?>
                                        <span class="badge text-bg-sky">Open</span>
                                    <?php } ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <!-- Bootstrap collapse: shows/hides the roster row below (no JS of our own) -->
                                    <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse"
                                            data-bs-target="#roster<?php echo $id; ?>" aria-expanded="false">
                                        Roster (<?php echo count($roster); ?>)
                                    </button>
                                    <?php if (!$ended) { ?>
                                        <a href="<?php echo $self; ?>&edit_play=<?php echo $id; ?>#openplays" class="btn btn-sm btn-outline-sky">Edit</a>
                                    <?php } ?>
                                    <!-- Bootstrap collapse opens an "Are you sure?" box (no custom JavaScript) -->
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse"
                                            data-bs-target="#delPlay<?php echo $id; ?>">Delete</button>
                                    <div class="collapse mt-2 text-wrap" id="delPlay<?php echo $id; ?>">
                                        <form action="<?php echo $self; ?>#openplays" method="POST">
                                            <input type="hidden" name="action" value="delete_play">
                                            <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                                            <input type="hidden" name="open_play_id" value="<?php echo $id; ?>">
                                            <span class="small d-block mb-1">Delete it and its <?php echo count($roster); ?> registration(s)?</span>
                                            <button type="submit" class="btn btn-sm btn-danger">Yes, delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <!-- Hidden roster row -->
                            <tr class="collapse" id="roster<?php echo $id; ?>">
                                <td colspan="6" class="bg-sunrise">
                                    <?php if (count($roster) == 0) { ?>
                                        <p class="text-muted small mb-0">No players registered yet.</p>
                                    <?php } else { ?>
                                        <table class="table table-sm mb-0">
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th>Player</th>
                                                    <th>Skill Level</th>
                                                    <th>Slots Reserved</th>
                                                    <th>Receipt</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($roster as $i => $r) { ?>
                                                    <tr>
                                                        <td><?php echo $i + 1; ?></td>
                                                        <td><?php echo htmlspecialchars($r['full_name']); ?></td>
                                                        <td><span class="badge <?php echo skill_badge_class($r['skill_level']); ?>"><?php echo htmlspecialchars($r['skill_level']); ?></span></td>
                                                        <td><?php echo $r['slots_reserved']; ?></td>
                                                        <td class="small font-monospace"><?php echo htmlspecialchars($r['receipt_ref']); ?></td>
                                                    </tr>
                                                <?php } ?>
                                            </tbody>
                                        </table>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</section>

<?php include '../includes/footer.php'; ?>
