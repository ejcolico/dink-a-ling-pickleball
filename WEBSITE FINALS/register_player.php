<?php
// Registration page for PLAYERS.
require_once 'includes/auth.php';
redirect_if_logged_in();
include 'config/db.php';

// Start with empty values so the form can refill itself if there's an error
$full_name = '';
$email = '';
$skill_level = 'Beginner';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. Get the values from the form
    $full_name = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $skill_level = $_POST['skill_level'] ?? '';

    // 2. Check them on the server too (HTML "required" can be bypassed)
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
    if (!in_array($skill_level, SKILL_LEVELS)) {
        $errors[] = 'Please choose your skill level.';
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

    // 4. Save the new player
    if (count($errors) == 0) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        // OUTPUT INSERTED.user_id gives back the new ID right away
        // (safer than SELECT MAX(id) if two people register at the same time)
        $sql = "INSERT INTO users (full_name, email, password_hash, role, skill_level)
                OUTPUT INSERTED.user_id
                VALUES (?, ?, ?, 'player', ?)";
        $params = [$full_name, $email, $password_hash, $skill_level];
        $result = sqlsrv_query($connect, $sql, $params);
        if ($result === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $row = sqlsrv_fetch_array($result);
        $new_id = $row['user_id'];

        // 5. Log them in and go to their dashboard
        login_user($new_id, $full_name, 'player', null);
        set_flash('success', 'Account created! Welcome to Dink-a-Ling, ' . $full_name . '.');
        header("Location: player/dashboard.php");
        exit;
    }
}

$pageTitle = 'Register as Player';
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

                        <!-- Left: why join -->
                        <div class="col-12 col-lg-4 bg-peach p-4 p-lg-5">
                            <p class="brand-logo fs-5 mb-2"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</p>
                            <h2 class="fw-bold">Join the game</h2>
                            <p class="mt-3">Create your free player account and get on the pickleball court faster.</p>
                            <ul class="mt-4">
                                <li>Book courts by the hour</li>
                                <li>Join open plays solo or with friends</li>
                                <li>Keep receipts of every game</li>
                            </ul>
                        </div>

                        <!-- Right: form -->
                        <div class="col-12 col-lg-8 p-4 p-lg-5">
                            <!-- Switch between the two registration types -->
                            <div class="d-flex gap-2 mb-4">
                                <a href="register_player.php" class="btn btn-sky btn-sm rounded-pill px-3">Player</a>
                                <a href="register_manager.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Venue Manager</a>
                            </div>

                            <h1 class="h3 mb-1">Register as Player</h1>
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

                            <form action="register_player.php" method="POST">
                                <fieldset class="border border-sky rounded-3 p-3 mb-3">
                                    <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">1. Account Information</legend>
                                    <div class="row">
                                        <div class="col-12 mb-3">
                                            <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="full_name" name="full_name"
                                                   value="<?php echo htmlspecialchars($full_name); ?>"
                                                   placeholder="Juan Dela Cruz" maxlength="100" required>
                                        </div>
                                        <div class="col-12 mb-3">
                                            <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                            <input type="email" class="form-control" id="email" name="email"
                                                   value="<?php echo htmlspecialchars($email); ?>"
                                                   placeholder="e.g. user6@gmail.com" maxlength="100" required>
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
                                    <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">2. Player Profile</legend>
                                    <div class="row">
                                        <div class="col-12 mb-3">
                                            <label class="form-label d-block">Pickleball Skill Level</label>
                                            <?php foreach (SKILL_LEVELS as $level) { ?>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="skill_level"
                                                           id="skill_<?php echo $level; ?>" value="<?php echo $level; ?>"
                                                           <?php if ($level == $skill_level) echo 'checked'; ?>>
                                                    <label class="form-check-label" for="skill_<?php echo $level; ?>"><?php echo $level; ?></label>
                                                </div>
                                            <?php } ?>
                                        </div>
                                    </div>
                                </fieldset>

                                <button type="submit" class="btn btn-coral w-100 py-2">Create Player Account</button>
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
