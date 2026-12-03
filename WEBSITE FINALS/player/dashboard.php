<?php
// PLAYER DASHBOARD – greeting card, upcoming open plays, upcoming court bookings,
// and the play history (past court bookings + past open plays).
// Every "View Receipt" button is a normal link to the receipt page.
$base = '../';
require_once '../includes/auth.php';
require_role('player', $base);
include '../config/db.php';

$player_id = $_SESSION['user_id'];


// 1. CANCEL BOOKING button (POST)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'cancel_booking') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);

    // The booking must be MINE and still Confirmed
    $sql = "SELECT booking_date, start_time, receipt_ref FROM court_bookings
            WHERE booking_id = ? AND player_id = ? AND booking_status = 'Confirmed'";
    $result = sqlsrv_query($connect, $sql, [$booking_id, $player_id]);
    if ($result === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    $booking = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

    if (!$booking) {
        set_flash('warning', 'That booking was not found.');
    } elseif ($booking['booking_date']->format('Y-m-d') . ' ' . $booking['start_time']->format('H:i') <= date('Y-m-d H:i')) {
        set_flash('warning', 'This booking has already started, so it can no longer be cancelled.');
    } else {
        // We keep the row (for the history) and only change its status.
        // book_court.php only counts Confirmed bookings, so those hours become OPEN again.
        $sql = "UPDATE court_bookings SET booking_status = 'Cancelled' WHERE booking_id = ? AND player_id = ?";
        $result = sqlsrv_query($connect, $sql, [$booking_id, $player_id]);
        if ($result === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        set_flash('success', 'Booking ' . $booking['receipt_ref'] . ' was cancelled. Those hours are open again.');
    }
    header("Location: dashboard.php#upcoming-courts");
    exit;
}


// 2. My details for the greeting card
$sql = "SELECT full_name, avatar_path, skill_level FROM users WHERE user_id = ?";
$result = sqlsrv_query($connect, $sql, [$player_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$user = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
$firstName = explode(' ', $user['full_name'])[0];


// 3. UPCOMING OPEN PLAYS I joined (registrations JOIN open_plays JOIN venues)
// "Upcoming" = the session hasn't ended yet.
$sql = "SELECT op.open_play_id, op.title, op.session_date, op.start_time, op.end_time,
               v.venue_name, r.slots_reserved, r.total_paid, r.receipt_ref
        FROM open_play_registrations r
        JOIN open_plays op ON op.open_play_id = r.open_play_id
        JOIN venues v ON v.venue_id = op.venue_id
        WHERE r.player_id = ? AND op.status = 'Open'
          AND (op.session_date > CAST(GETDATE() AS DATE)
               OR (op.session_date = CAST(GETDATE() AS DATE) AND op.end_time > CAST(GETDATE() AS TIME)))
        ORDER BY op.session_date, op.start_time";
$result = sqlsrv_query($connect, $sql, [$player_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$upcomingPlays = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $upcomingPlays[] = $row;
}


// 4. UPCOMING COURT BOOKINGS (court_bookings JOIN courts JOIN venues), Confirmed and not ended yet
$sql = "SELECT b.booking_id, b.receipt_ref, b.booking_date, b.start_time, b.end_time, b.total_amount,
               c.court_name, v.venue_name
        FROM court_bookings b
        JOIN courts c ON c.court_id = b.court_id
        JOIN venues v ON v.venue_id = c.venue_id
        WHERE b.player_id = ? AND b.booking_status = 'Confirmed'
          AND (b.booking_date > CAST(GETDATE() AS DATE)
               OR (b.booking_date = CAST(GETDATE() AS DATE) AND b.end_time > CAST(GETDATE() AS TIME)))
        ORDER BY b.booking_date, b.start_time";
$result = sqlsrv_query($connect, $sql, [$player_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$upcomingCourts = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $upcomingCourts[] = $row;
}


// 5. HISTORY – PAST COURT BOOKINGS: already ended, or cancelled. Newest first.
$sql = "SELECT b.receipt_ref, b.booking_date, b.start_time, b.end_time, b.total_amount, b.booking_status,
               c.court_name, v.venue_name
        FROM court_bookings b
        JOIN courts c ON c.court_id = b.court_id
        JOIN venues v ON v.venue_id = c.venue_id
        WHERE b.player_id = ?
          AND (b.booking_status = 'Cancelled'
               OR b.booking_date < CAST(GETDATE() AS DATE)
               OR (b.booking_date = CAST(GETDATE() AS DATE) AND b.end_time <= CAST(GETDATE() AS TIME)))
        ORDER BY b.booking_date DESC, b.start_time DESC";
$result = sqlsrv_query($connect, $sql, [$player_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$pastCourts = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $pastCourts[] = $row;
}


// 6. HISTORY – PAST OPEN PLAYS: already ended, or cancelled by the venue. Newest first.
$sql = "SELECT r.receipt_ref, r.slots_reserved, r.total_paid,
               op.title, op.session_date, op.start_time, op.end_time, op.status,
               v.venue_name
        FROM open_play_registrations r
        JOIN open_plays op ON op.open_play_id = r.open_play_id
        JOIN venues v ON v.venue_id = op.venue_id
        WHERE r.player_id = ?
          AND (op.status = 'Cancelled'
               OR op.session_date < CAST(GETDATE() AS DATE)
               OR (op.session_date = CAST(GETDATE() AS DATE) AND op.end_time <= CAST(GETDATE() AS TIME)))
        ORDER BY op.session_date DESC, op.start_time DESC";
$result = sqlsrv_query($connect, $sql, [$player_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$pastPlays = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $pastPlays[] = $row;
}

$now = date('Y-m-d H:i');

$pageTitle = 'My Dashboard';
$activePage = 'dashboard';
include '../includes/header.php';
?>

<!-- ========== GREETING CARD ========== -->
<section class="container py-3">
    <div class="card shadow-sm bg-peach p-4">
        <div class="row align-items-center g-3">
            <div class="col-auto">
                <?php echo avatar_tag($user['avatar_path'], $user['full_name'], 90, $base); ?>
            </div>
            <div class="col">
                <h1 class="h2 brand-logo mb-1">HELLO, <?php echo htmlspecialchars(strtoupper($firstName)); ?>!</h1>
                <p class="mb-1"><?php echo htmlspecialchars($user['full_name']); ?></p>
                <span class="badge <?php echo skill_badge_class($user['skill_level']); ?>"><?php echo htmlspecialchars($user['skill_level']); ?></span>
            </div>
        </div>

        <!-- Quick links -->
        <div class="d-flex flex-wrap gap-2 mt-4">
            <a href="../profile.php" class="btn btn-outline-dark btn-sm">Edit Profile</a>
            <a href="../courts.php" class="btn btn-coral btn-sm">Book a Court</a>
            <a href="../open_plays.php" class="btn btn-coral btn-sm">Join Open Play</a>
            <a href="#upcoming-open-plays" class="btn btn-outline-dark btn-sm">My Open Plays</a>
            <a href="#upcoming-courts" class="btn btn-outline-dark btn-sm">My Bookings</a>
            <a href="#history" class="btn btn-outline-dark btn-sm">Play History</a>
        </div>
    </div>
</section>

<!-- ========== UPCOMING (navbar link: #upcoming) ==========
     Each section has pt-5 (top padding) so the sticky navbar doesn't cover its title after a # jump. -->
<div id="upcoming">

    <!-- UPCOMING OPEN PLAYS -->
    <section id="upcoming-open-plays" class="container pt-5">
        <div class="card shadow-sm p-4">
            <h2 class="h4 mb-3">Upcoming Open Plays</h2>

            <?php if (count($upcomingPlays) == 0) { ?>
                <p class="text-muted mb-0">You haven't joined any upcoming open plays. <a href="../open_plays.php">Find one</a></p>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Session</th>
                                <th>Date &amp; Time</th>
                                <th>Slots</th>
                                <th>Total Paid</th>
                                <th>Receipt</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingPlays as $play) { ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($play['title']); ?></strong><br>
                                        <span class="small text-muted"><?php echo htmlspecialchars($play['venue_name']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-cream"><?php echo $play['session_date']->format('D, M j'); ?></span><br>
                                        <span class="small"><?php echo $play['start_time']->format('g:i A'); ?> – <?php echo $play['end_time']->format('g:i A'); ?></span>
                                    </td>
                                    <td><?php echo $play['slots_reserved']; ?></td>
                                    <td class="fw-semibold"><?php echo peso($play['total_paid']); ?></td>
                                    <td class="small font-monospace"><?php echo htmlspecialchars($play['receipt_ref']); ?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="../open_play_receipt.php?ref=<?php echo urlencode($play['receipt_ref']); ?>" class="btn btn-sm btn-outline-dark">View Receipt</a>
                                        <a href="../open_play_details.php?id=<?php echo $play['open_play_id']; ?>" class="btn btn-sm btn-sky">View / Leave</a>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </section>

    <!-- UPCOMING COURT BOOKINGS -->
    <section id="upcoming-courts" class="container pt-5">
        <div class="card shadow-sm p-4">
            <h2 class="h4 mb-3">Upcoming Court Bookings</h2>

            <?php if (count($upcomingCourts) == 0) { ?>
                <p class="text-muted mb-0">You have no upcoming court bookings. <a href="../courts.php">Book a court</a></p>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Court</th>
                                <th>Date &amp; Time</th>
                                <th>Total Paid</th>
                                <th>Receipt</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingCourts as $b) { ?>
                                <?php $started = ($b['booking_date']->format('Y-m-d') . ' ' . $b['start_time']->format('H:i') <= $now); ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($b['court_name']); ?></strong><br>
                                        <span class="small text-muted"><?php echo htmlspecialchars($b['venue_name']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-cream"><?php echo $b['booking_date']->format('D, M j'); ?></span><br>
                                        <span class="small"><?php echo $b['start_time']->format('g:i A'); ?> – <?php echo $b['end_time']->format('g:i A'); ?></span>
                                    </td>
                                    <td class="fw-semibold"><?php echo peso($b['total_amount']); ?></td>
                                    <td class="small font-monospace"><?php echo htmlspecialchars($b['receipt_ref']); ?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="../booking_confirmation.php?ref=<?php echo urlencode($b['receipt_ref']); ?>" class="btn btn-sm btn-outline-dark">View Receipt</a>
                                        <?php if ($started) { ?>
                                            <span class="badge text-bg-sky">In progress</span>
                                        <?php } else { ?>
                                            <!-- Bootstrap collapse opens an "Are you sure?" box under the buttons (no custom JavaScript) -->
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse"
                                                    data-bs-target="#cancel<?php echo $b['booking_id']; ?>">Cancel Booking</button>
                                            <div class="collapse mt-2" id="cancel<?php echo $b['booking_id']; ?>">
                                                <form action="dashboard.php" method="POST" class="text-wrap">
                                                    <input type="hidden" name="action" value="cancel_booking">
                                                    <input type="hidden" name="booking_id" value="<?php echo $b['booking_id']; ?>">
                                                    <span class="small d-block mb-1">Cancel this booking? The hours open up for other players.</span>
                                                    <button type="submit" class="btn btn-sm btn-danger">Yes, cancel it</button>
                                                </form>
                                            </div>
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
</div>

<!-- ========== PLAY HISTORY (two tables, one query each) ========== -->
<section id="history" class="container pt-5">
    <div class="card shadow-sm p-4">
        <h2 class="h4 mb-3">Play History</h2>

        <!-- Past court bookings -->
        <h3 class="h5 mt-2">Past Court Bookings</h3>
        <?php if (count($pastCourts) == 0) { ?>
            <p class="text-muted">No past court bookings yet.</p>
        <?php } else { ?>
            <div class="table-responsive mb-4">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Court</th>
                            <th>Date &amp; Time</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th class="text-end">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pastCourts as $b) { ?>
                            <?php
                            // A cancelled booking stays "Cancelled"; any other past booking is "Completed"
                            $status = ($b['booking_status'] == 'Cancelled') ? 'Cancelled' : 'Completed';
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($b['court_name']); ?></strong><br>
                                    <span class="small text-muted"><?php echo htmlspecialchars($b['venue_name']); ?></span>
                                </td>
                                <td>
                                    <?php echo $b['booking_date']->format('M j, Y'); ?><br>
                                    <span class="small"><?php echo $b['start_time']->format('g:i A'); ?> – <?php echo $b['end_time']->format('g:i A'); ?></span>
                                </td>
                                <td><span class="badge <?php echo ($status == 'Cancelled') ? 'text-bg-coral' : 'bg-secondary'; ?>"><?php echo $status; ?></span></td>
                                <td class="fw-semibold"><?php echo peso($b['total_amount']); ?></td>
                                <td class="text-end">
                                    <a href="../booking_confirmation.php?ref=<?php echo urlencode($b['receipt_ref']); ?>" class="btn btn-sm btn-outline-dark">View Receipt</a>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>

        <!-- Past open plays -->
        <h3 class="h5">Past Open Plays</h3>
        <?php if (count($pastPlays) == 0) { ?>
            <p class="text-muted mb-0">No past open plays yet.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Session</th>
                            <th>Date &amp; Time</th>
                            <th>Slots</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th class="text-end">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pastPlays as $p) { ?>
                            <?php $status = ($p['status'] == 'Cancelled') ? 'Cancelled' : 'Completed'; ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($p['title']); ?></strong><br>
                                    <span class="small text-muted"><?php echo htmlspecialchars($p['venue_name']); ?></span>
                                </td>
                                <td>
                                    <?php echo $p['session_date']->format('M j, Y'); ?><br>
                                    <span class="small"><?php echo $p['start_time']->format('g:i A'); ?> – <?php echo $p['end_time']->format('g:i A'); ?></span>
                                </td>
                                <td><?php echo $p['slots_reserved']; ?></td>
                                <td><span class="badge <?php echo ($status == 'Cancelled') ? 'text-bg-coral' : 'bg-secondary'; ?>"><?php echo $status; ?></span></td>
                                <td class="fw-semibold"><?php echo peso($p['total_paid']); ?></td>
                                <td class="text-end">
                                    <a href="../open_play_receipt.php?ref=<?php echo urlencode($p['receipt_ref']); ?>" class="btn btn-sm btn-outline-dark">View Receipt</a>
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
