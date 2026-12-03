<?php
// ABOUT PAGE – what Dink-a-Ling is and how it works.
// Public page with no database queries; it only uses the shared header and footer.
require_once 'includes/auth.php';

$pageTitle = 'About';
$activePage = 'about';
include 'includes/header.php';
?>

<!-- Title banner -->
<section class="bg-sunrise py-5">
    <div class="container">
        <a href="index.php" class="d-inline-block mb-3 fw-semibold text-decoration-none">&larr; Back to Home</a>
        <h1 class="display-5 brand-logo"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>About Dink-a-Ling</h1>
        <p class="fs-5 text-muted mb-0">Play Together: Sports Hub &amp; Community</p>
    </div>
</section>

<!-- What it is -->
<section class="container py-5">
    <div class="row g-4 align-items-center">
        <div class="col-12 col-lg-6">
            <h2 class="fw-bold">What is Dink-a-Ling?</h2>
            <p>Dink-a-Ling is a pickleball web app for courts around <strong>Imus and Dasmariñas, Cavite</strong>.
               It puts court rentals and public open play sessions in one place, so players spend less time
               messaging venues and more time on the court.</p>
            <p class="mb-0">There are two kinds of accounts: <strong>Players</strong>, who book courts and join open plays,
               and <strong>Venue Managers</strong>, who list their venues, set their rates and run open play sessions.</p>
        </div>
        <div class="col-12 col-lg-6">
            <img src="assets/img/venue2.jpg" alt="Pickleball courts" class="img-fluid rounded shadow-sm">
        </div>
    </div>
</section>

<!-- The two main features -->
<section class="bg-sunrise py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-12 col-md-6">
                <article class="card shadow-sm h-100 p-4">
                    <h2 class="h4 fw-bold">Court Rentals</h2>
                    <p>Have your own group? Rent a whole court by the hour.</p>
                    <ol class="mb-3">
                        <li>Search courts by location or name.</li>
                        <li>Pick a date and see every hour from 6:00 AM to 10:00 PM marked
                            <span class="badge text-bg-sky">OPEN</span>, <span class="badge bg-secondary">BOOKED</span>
                            or <span class="badge bg-dark">BLOCKED</span>.</li>
                        <li>Choose one or more hours in a row, review the ₱ total and confirm.</li>
                        <li>Get a printable receipt with a <strong>DAL-CB-</strong> number.</li>
                    </ol>
                    <a href="courts.php" class="btn btn-sky mt-auto">Browse Courts</a>
                </article>
            </div>
            <div class="col-12 col-md-6">
                <article class="card shadow-sm h-100 p-4">
                    <h2 class="h4 fw-bold">Open Plays</h2>
                    <p>No partner? Join a public session and meet other players.</p>
                    <ol class="mb-3">
                        <li>See upcoming sessions with their skill level, price per slot and slots left.</li>
                        <li>Check the roster to see who is already playing.</li>
                        <li>Reserve a slot for yourself, plus more if you bring guests.</li>
                        <li>Get a <strong>DAL-OP-</strong> receipt. Plans changed? Leave before it starts and your slots go back to the pool.</li>
                    </ol>
                    <a href="open_plays.php" class="btn btn-coral mt-auto">Find an Open Play</a>
                </article>
            </div>
        </div>
    </div>
</section>

<!-- For venue managers -->
<section class="container py-5">
    <h2 class="fw-bold">For Venue Managers</h2>
    <p>Managers get one dashboard to run their venue:</p>
    <ul>
        <li>Update the venue details and change the venue photo.</li>
        <li>Add courts, set hourly rates and switch courts Active or Inactive.</li>
        <li>Block hours for maintenance or holidays.</li>
        <li>Create open plays and see each session's roster.</li>
    </ul>
    <?php if (!is_logged_in()) { ?>
        <a href="register_manager.php" class="btn btn-outline-dark">Register a Venue</a>
    <?php } ?>
</section>

<?php include 'includes/footer.php'; ?>
