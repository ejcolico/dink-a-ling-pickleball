<?php
// OPEN PLAY RECEIPT – the receipt for one open play registration.
// Opened as open_play_receipt.php?ref=DAL-OP-XXXXXX
require_once 'includes/auth.php';
require_role('player');
include 'config/db.php';

$receipt_ref = $_GET['ref'] ?? '';

// Load the registration with its session, venue and player name (JOINs).
// "AND r.player_id = ?" makes sure players can only see THEIR OWN receipts.
$sql = "SELECT r.receipt_ref, r.slots_reserved, r.total_paid, r.joined_at,
               op.open_play_id, op.title, op.session_date, op.start_time, op.end_time, op.skill_level, op.status,
               v.venue_name, v.location, u.full_name
        FROM open_play_registrations r
        JOIN open_plays op ON op.open_play_id = r.open_play_id
        JOIN venues v      ON v.venue_id      = op.venue_id
        JOIN users u       ON u.user_id       = r.player_id
        WHERE r.receipt_ref = ? AND r.player_id = ?";
$result = sqlsrv_query($connect, $sql, [$receipt_ref, $_SESSION['user_id']]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$reg = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if (!$reg) {
    set_flash('warning', 'Receipt not found.');
    header("Location: player/dashboard.php");
    exit;
}

// Price per slot AT THE TIME OF JOINING, worked out from the saved total
// (the manager may have changed the price since then)
$pricePaid = $reg['total_paid'] / $reg['slots_reserved'];

$pageTitle = 'Open Play Receipt';
$activePage = 'openplays';
include 'includes/header.php';
?>

<section class="container py-3">
    <a href="open_play_details.php?id=<?php echo $reg['open_play_id']; ?>" class="d-inline-block mb-3 fw-semibold text-decoration-none d-print-none">&larr; Back to Open Play</a>

    <div class="row justify-content-center">
    <div class="col-12 col-md-9 col-lg-7">
    <div class="card shadow-sm p-4">
        <div class="text-center mb-3">
            <p class="brand-logo fs-3 mb-0"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</p>
            <p class="small text-muted mb-3">Open Play Receipt</p>
            <span class="badge <?php echo ($reg['status'] == 'Cancelled') ? 'text-bg-coral' : 'text-bg-sky'; ?> mb-2">
                <?php echo ($reg['status'] == 'Cancelled') ? 'Session Cancelled' : 'Registered'; ?>
            </span>
            <p class="font-monospace fs-4 fw-bold mb-0"><?php echo htmlspecialchars($reg['receipt_ref']); ?></p>
        </div>

        <table class="table mb-3">
            <tr><th class="w-50">Player</th><td><?php echo htmlspecialchars($reg['full_name']); ?></td></tr>
            <tr><th>Open Play</th><td><?php echo htmlspecialchars($reg['title']); ?><br>
                <span class="badge <?php echo skill_badge_class($reg['skill_level']); ?>"><?php echo htmlspecialchars($reg['skill_level']); ?></span></td></tr>
            <tr><th>Venue</th><td><?php echo htmlspecialchars($reg['venue_name']); ?><br>
                <span class="small text-muted"><?php echo htmlspecialchars($reg['location']); ?></span></td></tr>
            <tr><th>Date</th><td><?php echo $reg['session_date']->format('l, F j, Y'); ?></td></tr>
            <tr><th>Time</th><td><?php echo $reg['start_time']->format('g:i A'); ?> – <?php echo $reg['end_time']->format('g:i A'); ?></td></tr>
            <tr><th>Slots</th><td><?php echo $reg['slots_reserved']; ?> × <?php echo peso($pricePaid); ?></td></tr>
            <tr class="table-warning"><th>Total Paid</th><td class="fw-bold"><?php echo peso($reg['total_paid']); ?></td></tr>
            <tr><th>Joined on</th><td><?php echo $reg['joined_at']->format('M j, Y g:i A'); ?></td></tr>
        </table>

        <p class="small text-muted text-center">Show this receipt number at the venue front desk.</p>
        <p class="small text-muted text-center d-print-none">To print this receipt, press <kbd>Ctrl</kbd> + <kbd>P</kbd>.</p>

        <div class="d-print-none">
            <a href="player/dashboard.php" class="btn btn-sky w-100">Go to My Dashboard</a>
        </div>
    </div>
    </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
