<?php
// Registration page for VENUE MANAGERS.
// Creates the manager's account AND their first venue in one go.
require_once 'includes/auth.php';
redirect_if_logged_in();
include 'config/db.php';

$full_name = '';
$email = '';
$venue_name = '';
$location = '';
$description = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. Get the values from the form
    $full_name = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $venue_name = trim($_POST['venue_name'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $description = trim($_POST['description'] ?? '');

    // 2. Check the values on the server
    if ($full_name == '' || strlen($full_name) > 100) {
        $errors[] = 'Please enter your full name (up to 100 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password != $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }
    if ($venue_name == '' || strlen($venue_name) > 100) {
        $errors[] = 'Please enter your venue name (up to 100 characters).';
    }
    if ($location == '' || strlen($location) > 150) {
        $errors[] = 'Please enter the venue location (up to 150 characters).';
    }
    if (strlen($description) > 500) {
        $errors[] = 'The description can only be up to 500 characters.';
    }

    // 3. Make sure the email isn't already used
    if (count($errors) == 0) {
        $sql = "SELECT user_id FROM users WHERE email = ?";
        $result = sqlsrv_query($connect, $sql, [$email]);
        if ($result === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        if (sqlsrv_fetch_array($result)) {
            $errors[] = 'That email is already registered. Try logging in instead.';
        }
    }

    // 4. Upload the venue photo (optional)
    $photo_path = '';
    if (count($errors) == 0) {
        $upload = upload_image('venue_photo', 'venue');
        if ($upload['error'] != '') {
            $errors[] = $upload['error'];
        } else {
            $photo_path = $upload['path'];
        }
    }

    // 5. Save the manager and the venue together.
    // A transaction means: either BOTH inserts are saved, or NEITHER is.
    // So we never end up with a manager account that has no venue.
    if (count($errors) == 0) {
        sqlsrv_begin_transaction($connect);

        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $sql = "INSERT INTO users (full_name, email, password_hash, role)
                OUTPUT INSERTED.user_id
                VALUES (?, ?, ?, 'manager')";
        $result = sqlsrv_query($connect, $sql, [$full_name, $email, $password_hash]);

        if ($result !== false) {
            $row = sqlsrv_fetch_array($result);
            $new_id = $row['user_id'];

            // The venue points to its manager through manager_id (foreign key)
            $sql = "INSERT INTO venues (manager_id, venue_name, location, description, venue_photo)
                    VALUES (?, ?, ?, ?, ?)";
            $photo_value = ($photo_path == '') ? null : $photo_path;
            $params = [$new_id, $venue_name, $location, $description, $photo_value];
            $result = sqlsrv_query($connect, $sql, $params);
        }

        if ($result !== false) {
            sqlsrv_commit($connect);

            login_user($new_id, $full_name, 'manager', null);
            set_flash('success', 'Venue registered! Welcome to Dink-a-Ling, ' . $full_name . '. Next, add your courts.');
            header("Location: manager/dashboard.php");
            exit;
        } else {
            // Something failed: undo everything and remove the uploaded photo
            sqlsrv_rollback($connect);
            delete_upload($photo_path);
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

$pageTitle = 'Venue Registration';
$activePage = 'register';
include 'includes/header.php';
?>

<section class="py-3">
    <div class="container">
        <a href="index.php" class="d-inline-block mb-3 fw-semibold text-decoration-none">&larr; Back to Home</a>
        <div class="row justify-content-center">
            <div class="col-12 col-xl-10">
                <div class="card shadow-sm overflow-hidden">
                    <div class="row g-0">

                        <!-- Left: why list your venue -->
                        <div class="col-12 col-lg-4 bg-peach p-4 p-lg-5">
                            <p class="brand-logo fs-5 mb-2"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</p>
                            <h2 class="fw-bold">List your venue</h2>
                            <p class="mt-3">Put your pickleball courts on Dink-a-Ling and fill them with players from around Cavite.</p>
                            <ul class="mt-4">
                                <li>Set your own hourly court rates</li>
                                <li>Block hours for maintenance or holidays</li>
                                <li>Host open plays and see who's joining</li>
                            </ul>
                        </div>

                        <!-- Right: form -->
                        <div class="col-12 col-lg-8 p-4 p-lg-5">
                            <div class="d-flex gap-2 mb-4">
                                <a href="register_player.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Player</a>
                                <a href="register_manager.php" class="btn btn-sky btn-sm rounded-pill px-3">Venue Manager</a>
                            </div>

                            <h1 class="h3 mb-1">Venue Registration</h1>
                            <p class="text-muted mb-4">Fields with <span class="text-danger">*</span> are required.</p>

                            <?php if (count($errors) > 0) { ?>
                                <div class="alert alert-danger">
                                    <ul class="mb-0">
                                        <?php foreach ($errors as $err) { ?>
                                            <li><?php echo htmlspecialchars($err); ?></li>
                                        <?php } ?>
                                    </ul>
                                </div>
                            <?php } ?>

                            <!-- enctype is needed so the form can send the photo file -->
                            <form action="register_manager.php" method="POST" enctype="multipart/form-data">
                                <fieldset class="border border-sky rounded-3 p-3 mb-3">
                                    <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">1. Manager Account</legend>
                                    <div class="row">
                                        <div class="col-12 mb-3">
                                            <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="full_name" name="full_name"
                                                   value="<?php echo htmlspecialchars($full_name); ?>"
                                                   placeholder="Maria Santos" maxlength="100" required>
                                        </div>
                                        <div class="col-12 mb-3">
                                            <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                            <input type="email" class="form-control" id="email" name="email"
                                                   value="<?php echo htmlspecialchars($email); ?>"
                                                   placeholder="e.g. manager3@gmail.com" maxlength="100" required>
                                        </div>
                                        <div class="col-12 col-md-6 mb-3">
                                            <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                                            <input type="password" class="form-control" id="password" name="password" minlength="8" required>
                                            <div class="form-text">At least 8 characters.</div>
                                        </div>
                                        <div class="col-12 col-md-6 mb-3">
                                            <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required>
                                        </div>
                                    </div>
                                </fieldset>

                                <fieldset class="border border-sky rounded-3 p-3 mb-3">
                                    <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">2. Venue Details</legend>
                                    <div class="row">
                                        <div class="col-12 col-md-6 mb-3">
                                            <label for="venue_name" class="form-label">Venue Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="venue_name" name="venue_name"
                                                   value="<?php echo htmlspecialchars($venue_name); ?>"
                                                   placeholder="e.g. ALAB PICKLE" maxlength="100" required>
                                        </div>
                                        <div class="col-12 col-md-6 mb-3">
                                            <label for="location" class="form-label">Location <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="location" name="location"
                                                   value="<?php echo htmlspecialchars($location); ?>"
                                                   placeholder="Barangay, City, Province" maxlength="150" required>
                                        </div>
                                        <div class="col-12 mb-3">
                                            <label for="description" class="form-label">Short Description</label>
                                            <textarea class="form-control" id="description" name="description" rows="3" maxlength="500"
                                                      placeholder="Indoor or outdoor? Lights? Paddle rental? Starting rate in ₱?"><?php echo htmlspecialchars($description); ?></textarea>
                                        </div>
                                        <div class="col-12 mb-3">
                                            <label for="venue_photo" class="form-label">Venue Photo</label>
                                            <input type="file" class="form-control" id="venue_photo" name="venue_photo"
                                                   accept=".jpg, .jpeg, .png">
                                            <div class="form-text">Optional. JPG, JPEG or PNG, up to 2 MB. You can change it later.</div>                                        </div>
                                    </div>
                                </fieldset>

                                <button type="submit" class="btn btn-coral w-100 py-2">Register Venue</button>
                                <p class="text-center mt-3 mb-0">Already have an account? <a href="login.php">Log in</a></p>
                            </form>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
