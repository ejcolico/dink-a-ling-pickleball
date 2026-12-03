<?php
// PROFILE PAGE – view and edit your own account (players AND managers).
require_once 'includes/auth.php';
require_login();                   // guests get sent to login.php
include 'config/db.php';

$user_id = $_SESSION['user_id'];   // always use the ID from the session, never from the URL
$errors = [];


// 1. Load the current user's details
$sql = "SELECT full_name, email, role, avatar_path, skill_level, created_at FROM users WHERE user_id = ?";
$result = sqlsrv_query($connect, $sql, [$user_id]);
if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}
$user = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

// If the account was deleted while they were logged in, log them out
if (!$user) {
    header("Location: logout.php");
    exit;
}

$isPlayer = ($user['role'] == 'player');

// Values shown in the form (replaced by what they typed if there's an error)
$full_name = $user['full_name'];
$skill_level = $user['skill_level'];


// 2. Save changes
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    if ($isPlayer) {
        $skill_level = $_POST['skill_level'] ?? '';
    }

    // Check the values
    if ($full_name == '' || strlen($full_name) > 100) {
        $errors[] = 'Please enter your full name (up to 100 characters).';
    }
    if ($isPlayer && !in_array($skill_level, SKILL_LEVELS)) {
        $errors[] = 'Please choose your skill level.';
    }

    // Upload the new avatar (optional – if none is chosen we keep the old one)
    $new_avatar = '';
    if (count($errors) == 0) {
        $upload = upload_image('avatar', 'avatar');
        if ($upload['error'] != '') {
            $errors[] = $upload['error'];
        } else {
            $new_avatar = $upload['path'];
        }
    }

    if (count($errors) == 0) {
        // Keep the old photo unless a new one was uploaded
        if ($new_avatar != '') {
            $avatar_path = $new_avatar;
        } else {
            $avatar_path = $user['avatar_path'];
        }

        // Only players have a skill level to update
        if ($isPlayer) {
            $sql = "UPDATE users SET full_name = ?, skill_level = ?, avatar_path = ? WHERE user_id = ?";
            $params = [$full_name, $skill_level, $avatar_path, $user_id];
        } else {
            $sql = "UPDATE users SET full_name = ?, avatar_path = ? WHERE user_id = ?";
            $params = [$full_name, $avatar_path, $user_id];
        }

        $result = sqlsrv_query($connect, $sql, $params);
        if ($result === false) {
            delete_upload($new_avatar);       // don't leave an unused file behind
            die(print_r(sqlsrv_errors(), true));
        }

        // The update worked, so the old photo file is no longer needed
        if ($new_avatar != '') {
            delete_upload($user['avatar_path']);
        }

        // Update the session right away so the navbar shows the new name and photo
        $_SESSION['full_name'] = $full_name;
        $_SESSION['avatar_path'] = $avatar_path;

        set_flash('success', 'Your profile has been updated.');
        header("Location: profile.php");
        exit;
    }
}


$pageTitle = 'My Profile';
$activePage = 'profile';
include 'includes/header.php';
?>

<section class="container py-3">
    <!-- Breadcrumb: shows where you are and lets you go back -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item"><a href="<?php echo dashboard_link(); ?>"><?php echo $isPlayer ? 'My Dashboard' : 'Manager Dashboard'; ?></a></li>
            <li class="breadcrumb-item active" aria-current="page">Profile</li>
        </ol>
    </nav>

    <h1 class="fw-bold mb-4">My Profile</h1>

    <div class="row g-4">

        <!-- LEFT: current profile card -->
        <div class="col-12 col-lg-4">
            <div class="card shadow-sm text-center p-4">
                <div class="mb-3"><?php echo avatar_tag($user['avatar_path'], $user['full_name'], 130); ?></div>

                <h2 class="h4 mb-1"><?php echo htmlspecialchars($user['full_name']); ?></h2>
                <p class="text-muted small mb-2"><?php echo htmlspecialchars($user['email']); ?></p>

                <div class="d-flex justify-content-center gap-2 mb-3">
                    <span class="badge text-bg-peach"><?php echo $isPlayer ? 'Player' : 'Venue Manager'; ?></span>
                    <?php if ($isPlayer) { ?>
                        <span class="badge <?php echo skill_badge_class($user['skill_level']); ?>"><?php echo htmlspecialchars($user['skill_level']); ?></span>
                    <?php } ?>
                </div>

                <!-- created_at comes back as a DateTime object from sqlsrv -->
                <p class="small text-muted mb-0">Member since <?php echo $user['created_at']->format('F Y'); ?></p>
            </div>
        </div>

        <!-- RIGHT: edit form -->
        <div class="col-12 col-lg-8">
            <div class="card shadow-sm p-4">
                <h2 class="h4 mb-3">Edit Profile</h2>

                <?php if (count($errors) > 0) { ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $err) { ?>
                                <li><?php echo htmlspecialchars($err); ?></li>
                            <?php } ?>
                        </ul>
                    </div>
                <?php } ?>

                <!-- enctype is needed because this form can upload a photo -->
                <form action="profile.php" method="POST" enctype="multipart/form-data">
                    <fieldset class="border border-sky rounded-3 p-3 mb-3">
                        <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">Personal Details</legend>
                        <div class="row">
                            <div class="col-12 col-md-6 mb-3">
                                <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="full_name" name="full_name"
                                       value="<?php echo htmlspecialchars($full_name); ?>" maxlength="100" required>
                            </div>
                            <div class="col-12 col-md-6 mb-3">
                                <label for="email" class="form-label">Email Address</label>
                                <!-- Email is the login name, so it's shown but can't be changed here -->
                                <input type="email" class="form-control" id="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                            </div>

                            <?php if ($isPlayer) { ?>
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
                                    <div class="form-text">This shows next to your name on open play rosters.</div>
                                </div>
                            <?php } ?>
                        </div>
                    </fieldset>

                    <fieldset class="border border-sky rounded-3 p-3 mb-3">
                        <legend class="float-none w-auto fs-6 fw-semibold text-bg-sky rounded px-3 py-1">Avatar Photo</legend>
                        <div class="mb-3">
                            <label for="avatar" class="form-label">Upload a new photo</label>
                            <input type="file" class="form-control" id="avatar" name="avatar" accept=".jpg, .jpeg, .png">
                            <div class="form-text">JPG, JPEG or PNG, up to 2 MB. Leave empty to keep your current photo.</div>
                        </div>
                    </fieldset>

                    <div class="d-flex flex-column flex-sm-row gap-2">
                        <button type="submit" class="btn btn-sky px-4">Save Changes</button>
                        <a href="profile.php" class="btn btn-outline-secondary px-4">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

    </div>
</section>

<?php include 'includes/footer.php'; ?>
