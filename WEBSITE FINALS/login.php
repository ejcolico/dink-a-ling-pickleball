<?php
// One login page for BOTH players and venue managers.
// The role saved in the database decides which dashboard they go to.
require_once 'includes/auth.php';
redirect_if_logged_in();          // already logged in? go to the dashboard
include 'config/db.php';

$email = '';
$error = '';

// The form posts back to this same page
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    // Find the account by email (the ? is filled in safely by sqlsrv)
    $sql = "SELECT user_id, full_name, password_hash, role, avatar_path FROM users WHERE email = ?";
    $result = sqlsrv_query($connect, $sql, [$email]);
    if ($result === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    $user = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

    // password_verify() compares the typed password with the saved hash
    if ($user && password_verify($password, $user['password_hash'])) {
        login_user($user['user_id'], $user['full_name'], $user['role'], $user['avatar_path']);
        set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');

        // Go back to the page they were trying to open, or else to their dashboard
        if (isset($_SESSION['return_to'])) {
            $goTo = $_SESSION['return_to'];
            unset($_SESSION['return_to']);
            header("Location: " . $goTo);
        } else {
            header("Location: " . dashboard_link());
        }
        exit;
    } else {
        // Same message for wrong email OR wrong password, so nobody can guess which emails exist
        $error = 'Incorrect email or password.';
    }
}

$pageTitle = 'Log In';
$activePage = 'login';
include 'includes/header.php';
?>

<section class="py-3">
    <div class="container">
        <a href="index.php" class="d-inline-block mb-3 fw-semibold text-decoration-none">&larr; Back to Home</a>
        <div class="row justify-content-center">
            <div class="col-12 col-lg-10 col-xl-9">
                <div class="card shadow-sm overflow-hidden">
                    <div class="row g-0">

                        <!-- Left: welcome panel -->
                        <div class="col-12 col-md-5 bg-peach p-4 p-lg-5">
                            <p class="brand-logo fs-5 mb-2"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</p>
                            <h2 class="fw-bold">Welcome back, player!</h2>
                            <p class="mt-3">Play Together: Sports Hub &amp; Community. Log in to book a court, join an open play, or manage your venue.</p>
                            <p class="fst-italic small border-start border-3 border-coral ps-3 mt-4">"Pickleball: the only time it's acceptable to yell 'Nice dink!' in public."</p>                        </div>

                        <!-- Right: login form -->
                        <div class="col-12 col-md-7 p-4 p-lg-5">
                            <h1 class="h3 mb-1">Log In</h1>
                            <p class="text-muted mb-4">Players and venue managers use the same login.</p>

                            <?php if ($error != '') { ?>
                                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                            <?php } ?>

                            <form action="login.php" method="POST">
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?php echo htmlspecialchars($email); ?>"
                                           placeholder="e.g. user1@gmail.com" maxlength="100" required>
                                </div>

                                <div class="mb-4">
                                    <label for="password" class="form-label">Password</label>
                                    <input type="password" class="form-control" id="password" name="password" required>
                                </div>

                                <button type="submit" class="btn btn-sky w-100 py-2">Log In</button>
                            </form>

                            <hr class="my-4">
                            <p class="text-center mb-1">New here?</p>
                            <div class="d-flex flex-column flex-sm-row gap-2">
                                <a href="register_player.php" class="btn btn-outline-dark flex-fill">Register as Player</a>
                                <a href="register_manager.php" class="btn btn-outline-dark flex-fill">Register a Venue</a>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
