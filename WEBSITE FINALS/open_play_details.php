<?php
// OPEN PLAY DETAILS – one session: details, live slots left, roster of players,
// and the Join / Leave buttons for players.
// Opened as open_play_details.php?id=2
//
// POST action=join  -> reserve 1 or more slots (saved with a DAL-OP- receipt)
// POST action=leave -> delete my registration so the slots go back to the open pool
require_once 'includes/auth.php';

// Guests who press "Log In to Join" come back here with &join=1.
// require_role() remembers this page, sends them to login, and login sends them back.
if (isset($_GET['join'])) {
    require_role('player');
}

include 'config/db.php';

$open_play_id = (int) ($_POST['open_play_id'] ?? $_GET['id'] ?? 0);
$errors = [];


// Has the session already started? (Joining and leaving close when it starts.)
// session_date and start_time come from sqlsrv as DateTime objects.
function has_started($play) {
    $startsAt = $play['session_date']->format('Y-m-d') . ' ' . $play['start_time']->format('H:i');
    return date('Y-m-d H:i') >= $startsAt;
}


// 1. Handle the Join and Leave buttons
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_role('player');            // only players can join or leave
    $player_id = $_SESSION['user_id'];
    $action = $_POST['action'] ?? '';

    if ($action == 'join') {
        $slots = (int) ($_POST['slots'] ?? 0);

        // Transaction: the checks and the INSERT are saved together, or not at all
        sqlsrv_begin_transaction($connect);

        // Load the session fresh from the database (price, max slots, status)
        $sql = "SELECT title, session_date, start_time, max_slots, price_per_slot, status
                FROM open_plays
                WHERE open_play_id = ?";
        $result = sqlsrv_query($connect, $sql, [$open_play_id]);
        $play = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

        // How many slots are already taken (fresh count, inside the transaction)
        $sql = "SELECT ISNULL(SUM(slots_reserved), 0) AS taken FROM open_play_registrations WHERE open_play_id = ?";
        $result = sqlsrv_query($connect, $sql, [$open_play_id]);
        $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
        $taken = $row['taken'];

        // Did this player already join? (one registration per player per session)
        $sql = "SELECT COUNT(*) AS joined FROM open_play_registrations WHERE open_play_id = ? AND player_id = ?";
        $result = sqlsrv_query($connect, $sql, [$open_play_id, $player_id]);
        $row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
        $alreadyJoined = ($row['joined'] > 0);

        if (!$play) {
            $errors[] = 'That open play does not exist.';
        } else {
            $slotsLeft = $play['max_slots'] - $taken;

            if ($play['status'] != 'Open') {
                $errors[] = 'This session was cancelled by the venue.';
            } elseif (has_started($play)) {
                $errors[] = 'This session has already started, so joining is closed.';
            } elseif ($alreadyJoined) {
                $errors[] = 'You already joined this session.';
            } elseif ($slotsLeft <= 0) {
                $errors[] = 'Sorry, this session just filled up.';
            } elseif ($slots < 1 || $slots > $slotsLeft) {
                $errors[] = 'Please choose between 1 and ' . $slotsLeft . ' slot(s).';
            }
        }

        if (count($errors) > 0) {
            sqlsrv_rollback($connect);
        } else {
            // The total uses the price from the DATABASE, not from the browser
            $total = $slots * (float) $play['price_per_slot'];

            // Make a receipt number that isn't used yet (DAL-OP-XXXXXX)
            do {
                $receipt_ref = make_receipt_ref('OP');
                $result = sqlsrv_query($connect, "SELECT COUNT(*) AS used FROM open_play_registrations WHERE receipt_ref = ?", [$receipt_ref]);
                $check = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
            } while ($check['used'] > 0);

            // Save the registration
            $sql = "INSERT INTO open_play_registrations (open_play_id, player_id, slots_reserved, total_paid, receipt_ref)
                    VALUES (?, ?, ?, ?, ?)";
            $result = sqlsrv_query($connect, $sql, [$open_play_id, $player_id, $slots, $total, $receipt_ref]);

            if ($result === false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            sqlsrv_commit($connect);
            set_flash('success', 'You joined ' . $play['title'] . '! Your receipt number is ' . $receipt_ref . '.');
            header("Location: open_play_details.php?id=" . $open_play_id);
            exit;
        }
    }

    if ($action == 'leave') {
        // You can only leave before the session starts
        $sql = "SELECT session_date, start_time FROM open_plays WHERE open_play_id = ?";
        $result = sqlsrv_query($connect, $sql, [$open_play_id]);
        $play = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

        if (!$play) {
            $errors[] = 'That open play does not exist.';
        } elseif (has_started($play)) {
            $errors[] = 'This session has already started, so you can no longer leave it.';
        } else {
            // Delete MY registration only (player_id = me). Those slots go back to the open pool
            // because "slots left" is always counted from the registrations table.
            $sql = "DELETE FROM open_play_registrations WHERE open_play_id = ? AND player_id = ?";
            $result = sqlsrv_query($connect, $sql, [$open_play_id, $player_id]);
            if ($result === false) {
                die(print_r(sqlsrv_errors(), true));
            }

            if (sqlsrv_rows_affected($result) > 0) {
                set_flash('success', 'You left the session. Your slots are back in the open pool.');
            } else {
                set_flash('warning', 'You were not registered for this session.');
            }
            header("Location: open_play_details.php?id=" . $open_play_id);
            exit;
        }
    }
}


// 2. Load the session with its venue (JOIN) and live slots left (LEFT JOIN + SUM)
$sql = "SELECT op.open_play_id, op.title, op.session_date, op.start_time, op.end_time, op.skill_level,
               op.court_count, op.max_slots, op.price_per_slot, op.status,
               v.venue_name, v.location,
               op.max_slots - ISNULL(SUM(r.slots_reserved), 0) AS slots_left
        FROM open_plays op
        JOIN venues v ON v.venue_id = op.venue_id
        LEFT JOIN open_play_registrations r ON r.open_play_id = op.open_play_id
        WHERE op.open_play_id = ?
        GROUP BY op.open_play_id, op.title, op.session_date, op.start_time, op.end_time, op.skill_level,
                 op.court_count, op.max_slots, op.price_per_slot, op.status, v.venue_name, v.location";
$result = sqlsrv_query($connect, $sql, [$open_play_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$session = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if (!$session) {
    set_flash('warning', 'That open play was not found.');
    header("Location: open_plays.php");
    exit;
}

// 3. The roster: every registered player's name and skill level (JOIN users)
$sql = "SELECT r.player_id, r.slots_reserved, u.full_name, u.skill_level
        FROM open_play_registrations r
        JOIN users u ON u.user_id = r.player_id
        WHERE r.open_play_id = ?
        ORDER BY r.joined_at";
$result = sqlsrv_query($connect, $sql, [$open_play_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$roster = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $roster[] = $row;
}

// 4. If a player is logged in, find THEIR registration (with the receipt number)
$isPlayer = (is_logged_in() && $_SESSION['role'] == 'player');
$myReg = false;
if ($isPlayer) {
    $sql = "SELECT slots_reserved, total_paid, receipt_ref, joined_at
            FROM open_play_registrations
            WHERE open_play_id = ? AND player_id = ?";
    $result = sqlsrv_query($connect, $sql, [$open_play_id, $_SESSION['user_id']]);
    if ($result === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    $myReg = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
}

$started = has_started($session);
$canChange = ($session['status'] == 'Open' && !$started);    // joining/leaving is allowed

$pageTitle = $session['title'];
$activePage = 'openplays';
include 'includes/header.php';
?>

<section class="container py-3">
    <a href="open_plays.php" class="d-inline-block mb-3 fw-semibold text-decoration-none">&larr; Back to Open Plays</a>

    <?php if (count($errors) > 0) { ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $err) { ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>

    <div class="row g-4">

        <!-- LEFT: session details -->
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm p-4">
                <span class="badge <?php echo skill_badge_class($session['skill_level']); ?> mb-2"><?php echo htmlspecialchars($session['skill_level']); ?></span>
                <h1 class="h3 mb-1"><?php echo htmlspecialchars($session['title']); ?></h1>
                <p class="small text-muted mb-3">
                    <?php echo htmlspecialchars($session['venue_name']); ?> &middot; <?php echo htmlspecialchars($session['location']); ?>
                </p>

                <table class="table mb-3">
                    <tr><th class="w-50">Date</th><td><?php echo $session['session_date']->format('l, F j, Y'); ?></td></tr>
                    <tr><th>Time</th><td><?php echo $session['start_time']->format('g:i A'); ?> – <?php echo $session['end_time']->format('g:i A'); ?></td></tr>
                    <tr><th>Courts used</th><td><?php echo $session['court_count']; ?></td></tr>
                    <tr><th>Price</th><td class="fw-bold"><?php echo peso($session['price_per_slot']); ?> per slot</td></tr>
                    <tr>
                        <th>Slots</th>
                        <td>
                            <?php if ($session['slots_left'] > 0) { ?>
                                <span class="fw-semibold"><?php echo $session['slots_left']; ?> / <?php echo $session['max_slots']; ?> Slots Left</span>
                            <?php } else { ?>
                                <span class="badge text-bg-coral">FULL</span>
                            <?php } ?>
                        </td>
                    </tr>
                </table>

                <?php if ($session['status'] != 'Open') { ?>
                    <div class="alert alert-warning mb-0">This session was cancelled by the venue.</div>
                <?php } elseif ($started) { ?>
                    <div class="alert alert-secondary mb-0">This session has already started, so joining and leaving are closed.</div>
                <?php } ?>
            </div>
        </div>

        <!-- RIGHT: join / my reservation, then the roster -->
        <div class="col-12 col-lg-7">

            <?php if ($myReg) { ?>
                <!-- Already joined: show my reservation and the Leave button -->
                <div class="card shadow-sm p-4 mb-4">
                    <h2 class="h5 mb-3">Your Reservation</h2>
                    <table class="table table-sm mb-3">
                        <tr><th class="w-50">Receipt No.</th><td class="font-monospace fw-bold"><?php echo htmlspecialchars($myReg['receipt_ref']); ?></td></tr>
                        <tr><th>Slots reserved</th><td><?php echo $myReg['slots_reserved']; ?></td></tr>
                        <tr><th>Total paid</th><td class="fw-bold"><?php echo peso($myReg['total_paid']); ?></td></tr>
                        <tr><th>Joined on</th><td><?php echo $myReg['joined_at']->format('M j, Y g:i A'); ?></td></tr>
                    </table>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="open_play_receipt.php?ref=<?php echo urlencode($myReg['receipt_ref']); ?>" class="btn btn-sky">View Receipt</a>
                        <?php if ($canChange) { ?>
                            <!-- Bootstrap collapse opens an "Are you sure?" box (no custom JavaScript) -->
                            <button type="button" class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#leaveConfirm">
                                Leave Session / Cancel Reservation
                            </button>
                        <?php } ?>
                    </div>
                    <?php if ($canChange) { ?>
                        <div class="collapse mt-3" id="leaveConfirm">
                            <div class="alert alert-warning mb-0">
                                <p class="mb-2">Leave this session? Your slots will go back to the open pool.</p>
                                <form action="open_play_details.php" method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="leave">
                                    <input type="hidden" name="open_play_id" value="<?php echo $open_play_id; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Yes, leave</button>
                                </form>
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#leaveConfirm">No, stay</button>
                            </div>
                        </div>
                    <?php } ?>
                </div>

            <?php } elseif ($canChange && $session['slots_left'] > 0) { ?>
                <!-- Not joined yet and there's room -->
                <div class="card shadow-sm p-4 mb-4">
                    <h2 class="h5 mb-3">Join This Session</h2>

                    <?php if ($isPlayer) { ?>
                        <form action="open_play_details.php" method="POST">
                            <input type="hidden" name="action" value="join">
                            <input type="hidden" name="open_play_id" value="<?php echo $open_play_id; ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-7">
                                    <label for="slots" class="form-label">How many slots? (<?php echo peso($session['price_per_slot']); ?> each)</label>
                                    <!-- 1 slot for you, more if you bring guests (up to the slots left).
                                         PHP writes the total into each option, so no JavaScript is needed. -->
                                    <select class="form-select" id="slots" name="slots" required>
                                        <?php for ($i = 1; $i <= $session['slots_left']; $i++) { ?>
                                            <option value="<?php echo $i; ?>">
                                                <?php echo $i; ?><?php echo ($i == 1) ? ' (just me)' : ' (me + ' . ($i - 1) . ' guest' . ($i > 2 ? 's' : '') . ')'; ?>
                                                – <?php echo peso($i * $session['price_per_slot']); ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-5">
                                    <button type="submit" class="btn btn-coral w-100">Confirm &amp; Join</button>
                                </div>
                            </div>
                        </form>

                    <?php } elseif (!is_logged_in()) { ?>
                        <p class="text-muted">Log in as a player to reserve a slot.</p>
                        <a href="open_play_details.php?id=<?php echo $open_play_id; ?>&join=1" class="btn btn-coral">Log In to Join</a>

                    <?php } else { ?>
                        <p class="text-muted mb-0">Only players can join open plays.</p>
                    <?php } ?>
                </div>
            <?php } ?>

            <!-- ROSTER -->
            <div class="card shadow-sm p-4">
                <h2 class="h5 mb-3">Roster of Players
                    <span class="small text-muted fw-normal">(<?php echo $session['max_slots'] - $session['slots_left']; ?> of <?php echo $session['max_slots']; ?> slots taken)</span>
                </h2>

                <?php if (count($roster) == 0) { ?>
                    <p class="text-muted mb-0">No players yet. Be the first to join!</p>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Player</th>
                                    <th>Skill Level</th>
                                    <th class="text-end">Slots</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($roster as $i => $player) { ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($player['full_name']); ?>
                                            <?php if ($isPlayer && $player['player_id'] == $_SESSION['user_id']) { ?>
                                                <span class="badge text-bg-cream">You</span>
                                            <?php } ?>
                                        </td>
                                        <td><span class="badge <?php echo skill_badge_class($player['skill_level']); ?>"><?php echo htmlspecialchars($player['skill_level']); ?></span></td>
                                        <td class="text-end">
                                            <?php echo $player['slots_reserved']; ?>
                                            <?php if ($player['slots_reserved'] > 1) { ?>
                                                <span class="small text-muted">(+<?php echo $player['slots_reserved'] - 1; ?> guest<?php echo ($player['slots_reserved'] > 2) ? 's' : ''; ?>)</span>
                                            <?php } ?>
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

<?php include 'includes/footer.php'; ?>
