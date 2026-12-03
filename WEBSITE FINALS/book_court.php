<?php
// BOOKING ENGINE – pick a date, see the hourly slots (OPEN / BOOKED / BLOCKED),
// choose hours, review the summary, then confirm to save the booking.
//
// The page has 2 steps:
//   step "pick"   – date picker + slot grid           (GET, or POST with errors)
//   step "review" – summary with a Confirm button     (POST action=review)
// Pressing Confirm (POST action=confirm) saves the booking and goes to booking_confirmation.php.
require_once 'includes/auth.php';
require_role('player');            // only players can book (guests are sent to login first)
include 'config/db.php';

$player_id = $_SESSION['user_id'];
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+60 days'));     // can book up to 60 days ahead


// Turn a TIME value from sqlsrv (a DateTime object) into minutes after midnight, e.g. 7:30 AM -> 450
function to_minutes($time) {
    return (int) $time->format('G') * 60 + (int) $time->format('i');
}

// Build the list of hourly slots for one court on one date.
// Returns an array like: [6 => ['status' => 'OPEN', 'note' => ''], 7 => ['status' => 'BOOKED', ...], ...]
function get_slots($connect, $court_id, $booking_date) {
    // Confirmed bookings for this court on this date
    $booked = [];
    $sql = "SELECT start_time, end_time FROM court_bookings
            WHERE court_id = ? AND booking_date = ? AND booking_status = 'Confirmed'";
    $result = sqlsrv_query($connect, $sql, [$court_id, $booking_date]);
    if ($result === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
        $booked[] = $row;
    }

    // Hours the manager blocked (maintenance / holidays)
    $blocked = [];
    $sql = "SELECT start_time, end_time, reason FROM blocked_slots WHERE court_id = ? AND block_date = ?";
    $result = sqlsrv_query($connect, $sql, [$court_id, $booking_date]);
    if ($result === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
        $blocked[] = $row;
    }

    $slots = [];
    $isToday = ($booking_date == date('Y-m-d'));
    $currentHour = (int) date('G');

    for ($hour = OPEN_HOUR; $hour < CLOSE_HOUR; $hour++) {
        $status = 'OPEN';
        $note = '';
        $slotStart = $hour * 60;          // e.g. 7:00 AM = 420 minutes
        $slotEnd = ($hour + 1) * 60;      // e.g. 8:00 AM = 480 minutes

        // An hour that already started today can't be booked
        if ($isToday && $hour <= $currentHour) {
            $status = 'PAST';
        }

        // Two time ranges overlap when one starts before the other ends
        // AND ends after the other starts.
        foreach ($booked as $b) {
            if (to_minutes($b['start_time']) < $slotEnd && to_minutes($b['end_time']) > $slotStart) {
                $status = 'BOOKED';
            }
        }
        foreach ($blocked as $bl) {
            if (to_minutes($bl['start_time']) < $slotEnd && to_minutes($bl['end_time']) > $slotStart) {
                $status = 'BLOCKED';
                $note = $bl['reason'];
            }
        }

        $slots[$hour] = ['status' => $status, 'note' => $note];
    }
    return $slots;
}


// 1. Which court and date? (from the URL on first visit, or from the form after a POST)
$court_id = (int) ($_POST['court_id'] ?? $_GET['court_id'] ?? 0);
$booking_date = $_POST['booking_date'] ?? $_GET['date'] ?? $today;

// 2. Load the court (and its venue) – it must exist and be Active
$sql = "SELECT c.court_id, c.court_name, c.hourly_rate, v.venue_id, v.venue_name, v.location
        FROM courts c
        JOIN venues v ON v.venue_id = c.venue_id
        WHERE c.court_id = ? AND c.status = 'Active'";
$result = sqlsrv_query($connect, $sql, [$court_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$court = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if (!$court) {
    set_flash('warning', 'That court is not available. Please choose another one.');
    header("Location: courts.php");
    exit;
}

// 3. Check the date: must be a real date, not in the past, and not too far ahead
$errors = [];
$checkDate = DateTime::createFromFormat('Y-m-d', $booking_date);
if (!$checkDate || $checkDate->format('Y-m-d') != $booking_date || $booking_date < $today || $booking_date > $maxDate) {
    $errors[] = 'Please choose a date between today and ' . date('M j, Y', strtotime($maxDate)) . '.';
    $booking_date = $today;
}

// 4. Work out the slots for this court and date
$slots = get_slots($connect, $court_id, $booking_date);

$step = 'pick';
$chosenHours = [];       // hours the player ticked (so we can re-tick them if there's an error)


// 5. Handle the two buttons: "Review Booking" and "Confirm Booking"
if ($_SERVER['REQUEST_METHOD'] == 'POST' && count($errors) == 0) {
    $action = $_POST['action'] ?? '';

    if ($action == 'review') {
        // Ticked checkboxes come in as an array: slots[] = 7, 8, 9
        foreach ($_POST['slots'] ?? [] as $h) {
            $chosenHours[] = (int) $h;
        }
    } elseif ($action == 'confirm') {
        // The review page sends the start hour and the number of hours
        $start_hour = (int) ($_POST['start_hour'] ?? 0);
        $hour_count = (int) ($_POST['hour_count'] ?? 0);
        for ($i = 0; $i < $hour_count; $i++) {
            $chosenHours[] = $start_hour + $i;
        }
    }
    sort($chosenHours);

    // Check the chosen hours: at least one, all OPEN, and next to each other
    if (count($chosenHours) == 0) {
        $errors[] = 'Please pick at least one OPEN hour.';
    }
    for ($i = 0; $i < count($chosenHours); $i++) {
        $h = $chosenHours[$i];
        if (!isset($slots[$h]) || $slots[$h]['status'] != 'OPEN') {
            $errors[] = 'Sorry, ' . hour_label($h) . ' is no longer available. Please pick again.';
            break;
        }
        if ($i > 0 && $h != $chosenHours[$i - 1] + 1) {
            $errors[] = 'Please pick hours that are next to each other (for example 7:00 AM and 8:00 AM).';
            break;
        }
    }

    if (count($errors) == 0) {
        // Work out the booking. The total uses the rate from the DATABASE, not from the browser.
        $start_hour = $chosenHours[0];
        $hour_count = count($chosenHours);
        $end_hour = $start_hour + $hour_count;
        $total = $hour_count * (float) $court['hourly_rate'];

        if ($action == 'review') {
            $step = 'review';
        }

        if ($action == 'confirm') {
            $start_time = sprintf('%02d:00', $start_hour);   // e.g. "07:00"
            $end_time = sprintf('%02d:00', $end_hour);

            // Transaction: the clash check and the INSERT are saved together, or not at all
            sqlsrv_begin_transaction($connect);

            // Check one last time for a clash, in case someone booked these hours
            // while this player was on the review step.
            $sql = "SELECT COUNT(*) AS clashes FROM court_bookings
                    WHERE court_id = ? AND booking_date = ? AND booking_status = 'Confirmed'
                      AND start_time < ? AND end_time > ?";
            $result = sqlsrv_query($connect, $sql, [$court_id, $booking_date, $end_time, $start_time]);
            $clash = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

            $sql = "SELECT COUNT(*) AS clashes FROM blocked_slots
                    WHERE court_id = ? AND block_date = ? AND start_time < ? AND end_time > ?";
            $result = sqlsrv_query($connect, $sql, [$court_id, $booking_date, $end_time, $start_time]);
            $blockClash = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

            if ($clash['clashes'] > 0 || $blockClash['clashes'] > 0) {
                sqlsrv_rollback($connect);
                $errors[] = 'Sorry, someone just booked one of those hours. Please pick again.';
                $slots = get_slots($connect, $court_id, $booking_date);   // refresh the grid
            } else {
                // Make a receipt number that isn't used yet (DAL-CB-XXXXXX)
                do {
                    $receipt_ref = make_receipt_ref('CB');
                    $result = sqlsrv_query($connect, "SELECT COUNT(*) AS used FROM court_bookings WHERE receipt_ref = ?", [$receipt_ref]);
                    $check = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
                } while ($check['used'] > 0);

                // Save the booking
                $sql = "INSERT INTO court_bookings (court_id, player_id, booking_date, start_time, end_time, total_amount, receipt_ref)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                $params = [$court_id, $player_id, $booking_date, $start_time, $end_time, $total, $receipt_ref];
                $result = sqlsrv_query($connect, $sql, $params);

                if ($result === false) {
                    sqlsrv_rollback($connect);
                    die(print_r(sqlsrv_errors(), true));
                }

                sqlsrv_commit($connect);
                set_flash('success', 'Court booked! Your receipt number is ' . $receipt_ref . '.');
                header("Location: booking_confirmation.php?ref=" . urlencode($receipt_ref));
                exit;
            }
        }
    }
}

$pageTitle = 'Book ' . $court['court_name'];
$activePage = 'courts';
include 'includes/header.php';
?>

<section class="container py-3">
    <a href="courts.php?venue_id=<?php echo $court['venue_id']; ?>" class="d-inline-block mb-3 fw-semibold text-decoration-none">&larr; Back to Courts</a>

    <div class="row g-4">

        <!-- LEFT: court details -->
        <div class="col-12 col-lg-4">
            <div class="card shadow-sm p-4">
                <p class="small text-muted mb-1"><?php echo htmlspecialchars($court['venue_name']); ?></p>
                <h1 class="h3 mb-1"><?php echo htmlspecialchars($court['court_name']); ?></h1>
                <p class="small text-muted mb-3"><?php echo htmlspecialchars($court['location']); ?></p>
                <p class="mb-0">Rate: <span class="fw-bold"><?php echo peso($court['hourly_rate']); ?> / hour</span></p>
                <p class="small text-muted mb-0">Open daily, <?php echo hour_label(OPEN_HOUR); ?> – <?php echo hour_label(CLOSE_HOUR); ?></p>
            </div>
        </div>

        <!-- RIGHT: the booking steps -->
        <div class="col-12 col-lg-8">

            <?php if (count($errors) > 0) { ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $err) { ?>
                            <li><?php echo htmlspecialchars($err); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            <?php } ?>

            <?php if ($step == 'review') { ?>
                <!-- ===== STEP 2: REVIEW / CONFIRMATION SUMMARY ===== -->
                <div class="card shadow-sm p-4">
                    <h2 class="h4 mb-3">Confirm Your Booking</h2>
                    <table class="table mb-4">
                        <tr><th class="w-50">Venue</th><td><?php echo htmlspecialchars($court['venue_name']); ?></td></tr>
                        <tr><th>Court</th><td><?php echo htmlspecialchars($court['court_name']); ?></td></tr>
                        <tr><th>Date</th><td><?php echo date('l, F j, Y', strtotime($booking_date)); ?></td></tr>
                        <tr><th>Time</th><td><?php echo hour_label($start_hour); ?> – <?php echo hour_label($end_hour); ?></td></tr>
                        <tr><th>Hours</th><td><?php echo $hour_count; ?> × <?php echo peso($court['hourly_rate']); ?></td></tr>
                        <tr class="table-warning"><th>Total</th><td class="fw-bold"><?php echo peso($total); ?></td></tr>
                    </table>

                    <form action="book_court.php" method="POST" class="d-flex flex-column flex-sm-row gap-2">
                        <!-- Hidden fields carry the choice to the "confirm" step -->
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="court_id" value="<?php echo $court_id; ?>">
                        <input type="hidden" name="booking_date" value="<?php echo htmlspecialchars($booking_date); ?>">
                        <input type="hidden" name="start_hour" value="<?php echo $start_hour; ?>">
                        <input type="hidden" name="hour_count" value="<?php echo $hour_count; ?>">
                        <button type="submit" class="btn btn-coral px-4">Confirm Booking</button>
                        <a href="book_court.php?court_id=<?php echo $court_id; ?>&date=<?php echo urlencode($booking_date); ?>" class="btn btn-outline-secondary px-4">Change Hours</a>
                    </form>
                </div>

            <?php } else { ?>
                <!-- ===== STEP 1: PICK A DATE AND HOURS ===== -->
                <div class="card shadow-sm p-4">
                    <!-- Date picker (GET). Press "Show" to reload the page with that day's slots. -->
                    <form action="book_court.php" method="GET" class="row g-2 align-items-end mb-3">
                        <input type="hidden" name="court_id" value="<?php echo $court_id; ?>">
                        <div class="col-8 col-sm-6">
                            <label for="date" class="form-label fw-semibold mb-1">Choose a date</label>
                            <!-- min/max stop the user from picking a past date in the calendar -->
                            <input type="date" class="form-control" id="date" name="date"
                                   value="<?php echo htmlspecialchars($booking_date); ?>"
                                   min="<?php echo $today; ?>" max="<?php echo $maxDate; ?>" required>
                        </div>
                        <div class="col-4 col-sm-3">
                            <button type="submit" class="btn btn-sky w-100">Show</button>
                        </div>
                    </form>

                    <h2 class="h5 mb-1"><?php echo date('l, F j, Y', strtotime($booking_date)); ?></h2>
                    <p class="small text-muted mb-3">
                        <span class="me-3"><span class="badge text-bg-sky">OPEN</span> available</span>
                        <span class="me-3"><span class="badge bg-secondary">BOOKED</span> taken</span>
                        <span><span class="badge bg-dark">BLOCKED</span> closed by venue</span>
                    </p>

                    <!-- Slot grid (POST). Only OPEN hours are checkboxes; the others are disabled. -->
                    <form action="book_court.php" method="POST">
                        <input type="hidden" name="action" value="review">
                        <input type="hidden" name="court_id" value="<?php echo $court_id; ?>">
                        <input type="hidden" name="booking_date" value="<?php echo htmlspecialchars($booking_date); ?>">

                        <div class="row g-2">
                            <?php foreach ($slots as $hour => $slot) { ?>
                                <?php $label = hour_label($hour) . ' – ' . hour_label($hour + 1); ?>
                                <div class="col-12 col-sm-6 col-md-4">
                                    <?php if ($slot['status'] == 'OPEN') { ?>
                                        <!-- Bootstrap "btn-check": a checkbox that looks like a button (turns solid sky blue when ticked) -->
                                        <input type="checkbox" class="btn-check" name="slots[]" value="<?php echo $hour; ?>"
                                               id="slot<?php echo $hour; ?>" autocomplete="off"
                                               <?php if (in_array($hour, $chosenHours)) echo 'checked'; ?>>
                                        <label class="btn btn-outline-sky w-100 text-start" for="slot<?php echo $hour; ?>">
                                            <?php echo $label; ?> <span class="float-end small fw-bold">OPEN</span>
                                        </label>
                                    <?php } elseif ($slot['status'] == 'BOOKED') { ?>
                                        <button type="button" class="btn btn-secondary w-100 text-start" disabled>
                                            <?php echo $label; ?> <span class="float-end small fw-bold">BOOKED</span>
                                        </button>
                                    <?php } elseif ($slot['status'] == 'BLOCKED') { ?>
                                        <button type="button" class="btn btn-dark w-100 text-start" disabled title="<?php echo htmlspecialchars($slot['note']); ?>">
                                            <?php echo $label; ?> <span class="float-end small fw-bold">BLOCKED</span>
                                        </button>
                                    <?php } else { ?>
                                        <button type="button" class="btn btn-light border w-100 text-start" disabled>
                                            <?php echo $label; ?> <span class="float-end small fw-bold text-muted">PAST</span>
                                        </button>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>

                        <?php
                        // List the block reasons under the grid so players know why (e.g. "Net replacement")
                        $reasons = [];
                        foreach ($slots as $slot) {
                            if ($slot['status'] == 'BLOCKED' && !in_array($slot['note'], $reasons)) {
                                $reasons[] = $slot['note'];
                            }
                        }
                        ?>
                        <?php if (count($reasons) > 0) { ?>
                            <p class="small text-muted mt-2 mb-0">Blocked: <?php echo htmlspecialchars(implode(', ', $reasons)); ?></p>
                        <?php } ?>

                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mt-4">
                            <p class="mb-0 fw-semibold">Pick one or more hours next to each other (<?php echo peso($court['hourly_rate']); ?> each). The total is shown on the next step.</p>
                            <button type="submit" class="btn btn-sky px-4">Review Booking</button>
                        </div>
                    </form>
                </div>
            <?php } ?>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
