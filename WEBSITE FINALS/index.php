<?php
// LANDING PAGE – Dink-a-Ling
// Sections: hero, featured courts, upcoming open plays.
require_once 'includes/auth.php';
include 'config/db.php';


// 1. FEATURED COURTS
// JOIN venues with their ACTIVE courts, then GROUP BY venue so we get one row per venue
// with its cheapest rate (MIN) and how many courts it has (COUNT).
$sql = "SELECT TOP 4 v.venue_id, v.venue_name, v.location, v.venue_photo,
               MIN(c.hourly_rate) AS starting_rate,
               COUNT(c.court_id) AS court_count
        FROM venues v
        JOIN courts c ON c.venue_id = v.venue_id AND c.status = 'Active'
        GROUP BY v.venue_id, v.venue_name, v.location, v.venue_photo
        ORDER BY v.venue_id";
$result = sqlsrv_query($connect, $sql);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$venues = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $venues[] = $row;
}


// 2. UPCOMING OPEN PLAYS
// The venue name comes from a JOIN (open_plays only stores venue_id – 3NF).
// LEFT JOIN registrations so sessions with NO players yet still show up.
// slots_left = max_slots minus the slots already reserved (ISNULL turns "no rows" into 0).
$sql = "SELECT TOP 3 op.open_play_id, op.title, op.session_date, op.start_time, op.end_time,
               op.skill_level, op.max_slots, op.price_per_slot, v.venue_name,
               op.max_slots - ISNULL(SUM(r.slots_reserved), 0) AS slots_left
        FROM open_plays op
        JOIN venues v ON v.venue_id = op.venue_id
        LEFT JOIN open_play_registrations r ON r.open_play_id = op.open_play_id
        WHERE op.status = 'Open'
          AND (op.session_date > CAST(GETDATE() AS DATE)
               OR (op.session_date = CAST(GETDATE() AS DATE) AND op.end_time > CAST(GETDATE() AS TIME)))
        GROUP BY op.open_play_id, op.title, op.session_date, op.start_time, op.end_time,
                 op.skill_level, op.max_slots, op.price_per_slot, v.venue_name
        ORDER BY op.session_date, op.start_time";
$result = sqlsrv_query($connect, $sql);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$openPlays = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $openPlays[] = $row;
}

$pageTitle = 'Play Together: Sports Hub & Community';
$activePage = 'home';
include 'includes/header.php';
?>

<!-- ========== HERO ========== -->
<section class="bg-sunrise py-5">
    <div class="container">
        <div class="row align-items-center gy-4">
            <div class="col-12 col-lg-6">
                <h1 class="display-3 brand-logo"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</h1>
                <p class="fs-4 fw-semibold mt-2">Play Together: Sports Hub &amp; Community</p>
                <p class="fst-italic text-muted border-start border-3 border-coral ps-3">"Pickleball: The only time it's acceptable to yell 'Nice dink!' in public."</p>

                <!-- Quick actions -->
                <div class="d-flex flex-wrap gap-2 mt-4">
                    <a href="courts.php" class="btn btn-coral btn-lg">Browse Courts</a>
                    <a href="open_plays.php" class="btn btn-sky btn-lg">Join Open Plays</a>
                    <?php if (!is_logged_in()) { ?>
                        <a href="register_player.php" class="btn btn-outline-dark btn-lg">Register</a>
                    <?php } ?>
                </div>
            </div>
            <div class="col-12 col-lg-6">
                <img src="assets/img/venue1.jpg" alt="Pickleball courts" class="img-fluid rounded shadow-sm">
            </div>
        </div>
    </div>
</section>

<!-- ========== FEATURED COURTS ========== -->
<section id="courts" class="py-5">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 gap-2">
            <h2 class="fw-bold mb-0">Featured Courts</h2>
            <a href="courts.php">See all courts &rarr;</a>
        </div>

        <?php if (count($venues) == 0) { ?>
            <p class="text-muted">No venues with active courts yet.</p>
        <?php } ?>

        <div class="row g-4">
            <?php foreach ($venues as $venue) { ?>
                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="card shadow-sm h-100 overflow-hidden">
                        <?php echo venue_photo_tag($venue['venue_photo'], $venue['venue_name']); ?>
                        <div class="card-body">
                            <h3 class="h5 mb-1"><?php echo htmlspecialchars($venue['venue_name']); ?></h3>
                            <p class="small text-muted mb-2"><?php echo htmlspecialchars($venue['location']); ?></p>
                            <p class="mb-0">From <strong><?php echo peso($venue['starting_rate']); ?></strong> / hour
                                &middot; <?php echo $venue['court_count']; ?> court<?php echo ($venue['court_count'] > 1) ? 's' : ''; ?></p>
                        </div>
                        <div class="card-footer bg-transparent border-0 pb-3">
                            <a href="courts.php?venue_id=<?php echo $venue['venue_id']; ?>" class="btn btn-sky btn-sm w-100">View Courts</a>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</section>

<!-- ========== UPCOMING OPEN PLAYS ========== -->
<section id="openplays" class="py-5 bg-sunrise">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 gap-2">
            <h2 class="fw-bold mb-0">Upcoming Open Plays</h2>
            <a href="open_plays.php">See all open plays &rarr;</a>
        </div>

        <?php if (count($openPlays) == 0) { ?>
            <p class="text-muted">No upcoming open plays right now.</p>
        <?php } ?>

        <div class="row g-4">
            <?php foreach ($openPlays as $play) { ?>
                <div class="col-12 col-md-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <span class="badge <?php echo skill_badge_class($play['skill_level']); ?> mb-2"><?php echo htmlspecialchars($play['skill_level']); ?></span>
                            <h3 class="h5 mb-1"><?php echo htmlspecialchars($play['title']); ?></h3>
                            <p class="small text-muted mb-3"><?php echo htmlspecialchars($play['venue_name']); ?></p>

                            <!-- sqlsrv returns DATE and TIME columns as PHP DateTime objects, so we use ->format() -->
                            <p class="mb-1"><strong><?php echo $play['session_date']->format('D, M j'); ?></strong></p>
                            <p class="mb-1"><?php echo $play['start_time']->format('g:i A'); ?> – <?php echo $play['end_time']->format('g:i A'); ?></p>
                            <p class="mb-1 fw-bold"><?php echo peso($play['price_per_slot']); ?> per slot</p>
                            <?php if ($play['slots_left'] > 0) { ?>
                                <p class="mb-0 small"><?php echo $play['slots_left']; ?> / <?php echo $play['max_slots']; ?> Slots Left</p>
                            <?php } else { ?>
                                <p class="mb-0 small text-danger fw-bold">FULL</p>
                            <?php } ?>
                        </div>
                        <div class="card-footer bg-transparent border-0 pb-3">
                            <a href="open_play_details.php?id=<?php echo $play['open_play_id']; ?>" class="btn btn-coral btn-sm w-100">
                                <?php echo ($play['slots_left'] > 0) ? 'Join Game' : 'View Roster'; ?>
                            </a>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
