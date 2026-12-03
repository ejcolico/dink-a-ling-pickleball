<?php
// COURT CATALOG – list venues and their active courts, with search by location and court name.
// Public page: anyone can browse. Booking itself needs a player login (book_court.php).
require_once 'includes/auth.php';
include 'config/db.php';

// 1. Read the search values from the URL (GET form), e.g. courts.php?location=Imus&court=ALAB
$location = trim($_GET['location'] ?? '');
$court = trim($_GET['court'] ?? '');
$venue_id = (int) ($_GET['venue_id'] ?? 0);     // set when coming from a venue card on the home page

// 2. Build the query. We start with the base query and only add a filter if the user typed something.
// Every value still goes through a ? placeholder, never straight into the SQL text.
$sql = "SELECT v.venue_id, v.venue_name, v.location, v.description, v.venue_photo,
               c.court_id, c.court_name, c.hourly_rate
        FROM venues v
        JOIN courts c ON c.venue_id = v.venue_id
        WHERE c.status = 'Active'";
$params = [];

if ($location != '') {
    $sql .= " AND v.location LIKE ?";
    $params[] = '%' . $location . '%';          // % means "anything before/after"
}
if ($court != '') {
    // Match the court name OR the venue name, so "ALAB" finds all ALAB courts
    $sql .= " AND (c.court_name LIKE ? OR v.venue_name LIKE ?)";
    $params[] = '%' . $court . '%';
    $params[] = '%' . $court . '%';
}
if ($venue_id > 0) {
    $sql .= " AND v.venue_id = ?";
    $params[] = $venue_id;
}

$sql .= " ORDER BY v.venue_name, c.court_name";

$result = sqlsrv_query($connect, $sql, $params);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}

// 3. The query gives one row per COURT. Group them by venue in PHP,
// so each venue card can list its own courts.
$venues = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    $id = $row['venue_id'];

    // First time we see this venue: save its details and start an empty court list
    if (!isset($venues[$id])) {
        $venues[$id] = [
            'venue_name' => $row['venue_name'],
            'location' => $row['location'],
            'description' => $row['description'],
            'venue_photo' => $row['venue_photo'],
            'courts' => []
        ];
    }

    $venues[$id]['courts'][] = [
        'court_id' => $row['court_id'],
        'court_name' => $row['court_name'],
        'hourly_rate' => $row['hourly_rate']
    ];
}

$isManager = (is_logged_in() && $_SESSION['role'] == 'manager');
$isFiltered = ($location != '' || $court != '' || $venue_id > 0);

$pageTitle = 'Courts';
$activePage = 'courts';
include 'includes/header.php';
?>

<section class="container py-3">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Courts</li>
        </ol>
    </nav>

    <h1 class="fw-bold">Court Rental</h1>
    <p class="text-muted">Find a pickleball court near you and book it by the hour.</p>

    <!-- SEARCH FORM (GET, so the search shows in the URL and can be bookmarked) -->
    <form action="courts.php" method="GET" class="card shadow-sm p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label for="location" class="form-label small fw-semibold mb-1">Location</label>
                <input type="text" class="form-control" id="location" name="location"
                       value="<?php echo htmlspecialchars($location); ?>" placeholder="e.g. Imus, Dasmariñas">
            </div>
            <div class="col-12 col-md-4">
                <label for="court" class="form-label small fw-semibold mb-1">Court or venue name</label>
                <input type="text" class="form-control" id="court" name="court"
                       value="<?php echo htmlspecialchars($court); ?>" placeholder="e.g. ALAB">
            </div>
            <div class="col-6 col-md-2">
                <button type="submit" class="btn btn-sky w-100">Search</button>
            </div>
            <div class="col-6 col-md-1">
                <!-- Reset = just open the page with no filters -->
                <a href="courts.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </div>
    </form>

    <p class="small text-muted">
        <?php echo count($venues); ?> venue<?php echo (count($venues) == 1) ? '' : 's'; ?> found
        <?php if ($isFiltered) { ?> &middot; <a href="courts.php">show all</a><?php } ?>
    </p>

    <?php if (count($venues) == 0) { ?>
        <div class="alert alert-light border">No courts match your search. Try another location or name, or press <strong>Reset</strong>.</div>
    <?php } ?>

    <!-- ONE CARD PER VENUE -->
    <?php foreach ($venues as $venue) { ?>
        <div class="card shadow-sm mb-4 overflow-hidden">
            <div class="row g-0">
                <div class="col-12 col-md-4">
                    <?php echo venue_photo_tag($venue['venue_photo'], $venue['venue_name'], '', 'img-fluid'); ?>
                </div>
                <div class="col-12 col-md-8">
                    <div class="card-body">
                        <h2 class="h4 mb-1"><?php echo htmlspecialchars($venue['venue_name']); ?></h2>
                        <p class="small text-muted mb-2"><?php echo htmlspecialchars($venue['location']); ?></p>
                        <p class="mb-3"><?php echo htmlspecialchars($venue['description']); ?></p>

                        <!-- The venue's courts -->
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Court</th>
                                        <th>Rate</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($venue['courts'] as $c) { ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($c['court_name']); ?></td>
                                            <td class="fw-bold"><?php echo peso($c['hourly_rate']); ?> / hour</td>
                                            <td class="text-end">
                                                <?php if ($isManager) { ?>
                                                    <span class="small text-muted">Players only</span>
                                                <?php } else { ?>
                                                    <a href="book_court.php?court_id=<?php echo $c['court_id']; ?>" class="btn btn-coral btn-sm">Book Court</a>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php } ?>
</section>

<?php include 'includes/footer.php'; ?>
