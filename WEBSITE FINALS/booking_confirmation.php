<?php
// BOOKING CONFIRMATION – the receipt shown right after a court is booked.
// Opened as booking_confirmation.php?ref=DAL-CB-XXXXXX
require_once 'includes/auth.php';
require_role('player');
include 'config/db.php';

$receipt_ref = $_GET['ref'] ?? '';

// Load the booking with its court, venue and player name (JOINs).
// "AND b.player_id = ?" makes sure players can only see THEIR OWN receipts.
$sql = "SELECT b.receipt_ref, b.booking_date, b.start_time, b.end_time, b.total_amount,
               b.booking_status, b.created_at,
               c.court_name, v.venue_name, v.location, u.full_name
        FROM court_bookings b
        JOIN courts c ON c.court_id = b.court_id
        JOIN venues v ON v.venue_id = c.venue_id
        JOIN users u  ON u.user_id  = b.player_id
        WHERE b.receipt_ref = ? AND b.player_id = ?";
$result = sqlsrv_query($connect, $sql, [$receipt_ref, $_SESSION['user_id']]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$booking = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if (!$booking) {
    set_flash('warning', 'Receipt not found.');
    header("Location: player/dashboard.php");
    exit;
}

// How many hours? (end hour minus start hour)
$hours = (int) $booking['end_time']->format('G') - (int) $booking['start_time']->format('G');

// Rate per hour AT THE TIME OF BOOKING, worked out from the saved total
// (the court's current rate may have changed since then)
$ratePaid = $booking['total_amount'] / $hours;

$pageTitle = 'Booking Confirmed';
$activePage = 'courts';
include 'includes/header.php';
?>

<section class="container py-3">
    <a href="courts.php" class="d-inline-block mb-3 fw-semibold text-decoration-none d-print-none">&larr; Back to Courts</a>

    <div class="row justify-content-center">
    <div class="col-12 col-md-9 col-lg-7">
    <div class="card shadow-sm p-4">
        <div class="text-center mb-3">
            <p class="brand-logo fs-3 mb-0"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</p>
            <p class="small text-muted mb-3">Court Booking Receipt</p>
            <span class="badge <?php echo ($booking['booking_status'] == 'Cancelled') ? 'text-bg-coral' : 'text-bg-sky'; ?> mb-2"><?php echo htmlspecialchars($booking['booking_status']); ?></span>
            <p class="font-monospace fs-4 fw-bold mb-0"><?php echo htmlspecialchars($booking['receipt_ref']); ?></p>
        </div>

        <table class="table mb-3">
            <tr><th class="w-50">Player</th><td><?php echo htmlspecialchars($booking['full_name']); ?></td></tr>
            <tr><th>Venue</th><td><?php echo htmlspecialchars($booking['venue_name']); ?><br>
                <span class="small text-muted"><?php echo htmlspecialchars($booking['location']); ?></span></td></tr>
            <tr><th>Court</th><td><?php echo htmlspecialchars($booking['court_name']); ?></td></tr>
            <tr><th>Date</th><td><?php echo $booking['booking_date']->format('l, F j, Y'); ?></td></tr>
            <tr><th>Time</th><td><?php echo $booking['start_time']->format('g:i A'); ?> – <?php echo $booking['end_time']->format('g:i A'); ?></td></tr>
            <tr><th>Hours</th><td><?php echo $hours; ?> × <?php echo peso($ratePaid); ?></td></tr>
            <tr class="table-warning"><th>Total</th><td class="fw-bold"><?php echo peso($booking['total_amount']); ?></td></tr>
            <tr><th>Booked on</th><td><?php echo $booking['created_at']->format('M j, Y g:i A'); ?></td></tr>
        </table>

        <p class="small text-muted text-center">Show this receipt number at the venue front desk.</p>
        <!-- No JavaScript print button: the browser's own print (Ctrl + P) works, and d-print-none hides the navbar and buttons -->
        <p class="small text-muted text-center d-print-none">To print this receipt, press <kbd>Ctrl</kbd> + <kbd>P</kbd>.</p>

        <div class="d-print-none">
            <a href="player/dashboard.php" class="btn btn-sky w-100">Go to My Dashboard</a>
        </div>
    </div>
    </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
