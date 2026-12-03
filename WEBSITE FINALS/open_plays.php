<?php
// OPEN PLAY LISTINGS – all upcoming open play sessions, with a filter by date and venue.
// Public page: anyone can browse. Joining happens on open_play_details.php.
require_once 'includes/auth.php';
include 'config/db.php';

// 1. Read the filter values from the URL (GET form), e.g. open_plays.php?date=2026-12-05&venue_id=2
$filterDate = trim($_GET['date'] ?? '');
$filterVenue = (int) ($_GET['venue_id'] ?? 0);

// Ignore a date that isn't a real YYYY-MM-DD date
$checkDate = DateTime::createFromFormat('Y-m-d', $filterDate);
if ($filterDate != '' && (!$checkDate || $checkDate->format('Y-m-d') != $filterDate)) {
    $filterDate = '';
}

// 2. Venues for the dropdown
$venueList = [];
$result = sqlsrv_query($connect, "SELECT venue_id, venue_name FROM venues ORDER BY venue_name");
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $venueList[] = $row;
}

// 3. Upcoming open sessions.
// The venue name and location come from a JOIN (open_plays only stores venue_id – 3NF).
// LEFT JOIN registrations so sessions with NO players yet still show up.
// slots_left = max_slots minus the slots already reserved (ISNULL turns "no rows" into 0).
$sql = "SELECT op.open_play_id, op.title, op.session_date, op.start_time, op.end_time,
               op.skill_level, op.max_slots, op.price_per_slot, v.venue_name, v.location,
               op.max_slots - ISNULL(SUM(r.slots_reserved), 0) AS slots_left
        FROM open_plays op
        JOIN venues v ON v.venue_id = op.venue_id
        LEFT JOIN open_play_registrations r ON r.open_play_id = op.open_play_id
        WHERE op.status = 'Open'
          AND (op.session_date > CAST(GETDATE() AS DATE)
               OR (op.session_date = CAST(GETDATE() AS DATE) AND op.end_time > CAST(GETDATE() AS TIME)))";
$params = [];

// Only add a filter if the user picked something (values still go through ? placeholders)
if ($filterDate != '') {
    $sql .= " AND op.session_date = ?";
    $params[] = $filterDate;
}
if ($filterVenue > 0) {
    $sql .= " AND op.venue_id = ?";
    $params[] = $filterVenue;
}

$sql .= " GROUP BY op.open_play_id, op.title, op.session_date, op.start_time, op.end_time,
                   op.skill_level, op.max_slots, op.price_per_slot, v.venue_name, v.location
          ORDER BY op.session_date, op.start_time";

$result = sqlsrv_query($connect, $sql, $params);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$openPlays = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $openPlays[] = $row;
}

$isFiltered = ($filterDate != '' || $filterVenue > 0);

$pageTitle = 'Open Plays';
$activePage = 'openplays';
include 'includes/header.php';
?>

<section class="container py-3">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Open Plays</li>
        </ol>
    </nav>

    <h1 class="fw-bold">Open Plays</h1>
    <p class="text-muted">No partner? No problem. Reserve a slot in a public session and meet other players.</p>

    <!-- FILTER FORM (GET, so the filter shows in the URL) -->
    <form action="open_plays.php" method="GET" class="card shadow-sm p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="date" class="form-label small fw-semibold mb-1">Date</label>
                <input type="date" class="form-control" id="date" name="date"
                       value="<?php echo htmlspecialchars($filterDate); ?>" min="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="col-12 col-md-5">
                <label for="venue_id" class="form-label small fw-semibold mb-1">Venue</label>
                <select class="form-select" id="venue_id" name="venue_id">
                    <option value="0">All venues</option>
                    <?php foreach ($venueList as $v) { ?>
                        <option value="<?php echo $v['venue_id']; ?>" <?php if ($v['venue_id'] == $filterVenue) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($v['venue_name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <button type="submit" class="btn btn-sky w-100">Filter</button>
            </div>
            <div class="col-6 col-md-1">
                <!-- Reset = just open the page with no filters -->
                <a href="open_plays.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </div>
    </form>

    <p class="small text-muted">
        <?php echo count($openPlays); ?> session<?php echo (count($openPlays) == 1) ? '' : 's'; ?> found
        <?php if ($isFiltered) { ?> &middot; <a href="open_plays.php">show all</a><?php } ?>
    </p>

    <?php if (count($openPlays) == 0) { ?>
        <div class="alert alert-light border">No upcoming open plays match your filter. Try another date or venue, or press <strong>Reset</strong>.</div>
    <?php } ?>

    <!-- ONE CARD PER SESSION -->
    <div class="row g-4">
        <?php foreach ($openPlays as $play) { ?>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge <?php echo skill_badge_class($play['skill_level']); ?>"><?php echo htmlspecialchars($play['skill_level']); ?></span>
                            <?php if ($play['slots_left'] <= 0) { ?>
                                <span class="badge text-bg-coral">FULL</span>
                            <?php } ?>
                        </div>
                        <h2 class="h5 mb-1"><?php echo htmlspecialchars($play['title']); ?></h2>
                        <p class="small text-muted mb-3">
                            <?php echo htmlspecialchars($play['venue_name']); ?><br>
                            <?php echo htmlspecialchars($play['location']); ?>
                        </p>

                        <!-- sqlsrv returns DATE and TIME columns as PHP DateTime objects, so we use ->format() -->
                        <p class="mb-1"><strong><?php echo $play['session_date']->format('l, M j, Y'); ?></strong></p>
                        <p class="mb-1"><?php echo $play['start_time']->format('g:i A'); ?> – <?php echo $play['end_time']->format('g:i A'); ?></p>
                        <p class="mb-1 fw-bold"><?php echo peso($play['price_per_slot']); ?> per slot</p>
                        <?php if ($play['slots_left'] > 0) { ?>
                            <p class="mb-0 small fw-semibold"><?php echo $play['slots_left']; ?> / <?php echo $play['max_slots']; ?> Slots Left</p>
                        <?php } else { ?>
                            <p class="mb-0 small fw-semibold text-danger">0 / <?php echo $play['max_slots']; ?> Slots Left</p>
                        <?php } ?>
                    </div>
                    <div class="card-footer bg-transparent border-0 pb-3">
                        <a href="open_play_details.php?id=<?php echo $play['open_play_id']; ?>" class="btn btn-coral btn-sm w-100">View Roster &amp; Join</a>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
