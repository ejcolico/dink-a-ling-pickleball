<?php
// Small helper functions and lists shared by many pages of Dink-a-Ling.

// Use Philippine time for date() and "today" checks
// (XAMPP's PHP defaults to Europe/Berlin, which would make "today" wrong at night)
date_default_timezone_set('Asia/Manila');

// Court opening hours used by the booking page: first slot 6:00 AM, last slot ends 10:00 PM
const OPEN_HOUR = 6;
const CLOSE_HOUR = 22;

// Skill level options (also used to double-check what the user sent)
const SKILL_LEVELS = ['Beginner', 'Intermediate', 'Advanced'];


// Show money in pesos, e.g. 1500 -> "₱1,500.00"
// (sqlsrv gives DECIMAL columns back as text, so we turn it into a number first)
function peso($amount) {
    return '₱' . number_format((float) $amount, 2);
}

// Badge color for each skill level (our text-bg-* classes in style.css set the background AND the text color)
function skill_badge_class($level) {
    if ($level == 'Beginner') {
        return 'text-bg-sky';
    } elseif ($level == 'Intermediate') {
        return 'text-bg-cream';
    } elseif ($level == 'Advanced') {
        return 'text-bg-coral';
    }
    return 'text-bg-peach';     // All Levels
}

// A venue photo, or a grey 4:3 "No photo yet" box when the venue has no photo.
// $base is '../' for pages inside player/ or manager/
function venue_photo_tag($photo, $venue_name, $base = '', $class = 'card-img-top') {
    if (!empty($photo)) {
        return '<img src="' . $base . htmlspecialchars($photo) . '" class="' . $class . '" alt="' . htmlspecialchars($venue_name) . '">';
    }
    // Bootstrap's "ratio ratio-4x3" keeps the box the same shape as our photos
    return '<div class="ratio ratio-4x3 bg-secondary bg-opacity-25">'
         . '<div class="d-flex align-items-center justify-content-center text-muted">No photo yet</div></div>';
}

// A round avatar photo, or a sky-blue circle with the first letter of the name when there's no photo.
function avatar_tag($avatar_path, $full_name, $size, $base = '') {
    if (!empty($avatar_path)) {
        return '<img src="' . $base . htmlspecialchars($avatar_path) . '" alt="Avatar" width="' . $size . '" height="' . $size . '"'
             . ' class="rounded-circle border border-3 border-cream">';
    }
    return '<span class="badge rounded-circle text-bg-sky fs-1 px-4 py-3">'
         . htmlspecialchars(strtoupper(substr($full_name, 0, 1))) . '</span>';
}

// Turn an hour number into a label, e.g. 6 -> "6:00 AM", 13 -> "1:00 PM"
function hour_label($hour) {
    return date('g:i A', mktime($hour, 0, 0));
}

// Make a receipt number like DAL-CB-7F3A9C (court booking) or DAL-OP-2B81E4 (open play)
// random_bytes(3) gives 3 random bytes -> bin2hex turns them into 6 hex characters.
// The receipt_ref column is UNIQUE, so the database also blocks any duplicate.
function make_receipt_ref($type) {
    return 'DAL-' . $type . '-' . strtoupper(bin2hex(random_bytes(3)));
}


// Save a one-time message to show on the next page, e.g. "Welcome back!"
// $type is a Bootstrap color: success, danger, warning, info
function set_flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

// Show the saved message as a Bootstrap alert, then delete it so it only shows once
function show_flash() {
    if (isset($_SESSION['flash'])) {
        $type = $_SESSION['flash']['type'];
        $message = $_SESSION['flash']['message'];
        unset($_SESSION['flash']);

        echo '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert">';
        echo htmlspecialchars($message);
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
    }
}


// Upload an image into the uploads/ folder (same idea as Lab 5).
// $field  = the name of the <input type="file">
// $prefix = start of the new file name, e.g. "avatar" or "venue"
// Returns ['path' => 'uploads/...', 'error' => ''].
// If no file was chosen, both are empty (the photo is optional).
function upload_image($field, $prefix) {
    // No file chosen -> nothing to do
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] == UPLOAD_ERR_NO_FILE) {
        return ['path' => '', 'error' => ''];
    }

    if ($_FILES[$field]['error'] != UPLOAD_ERR_OK) {
        return ['path' => '', 'error' => 'The upload failed. Please try again.'];
    }

    // Limit the size to 2 MB
    if ($_FILES[$field]['size'] > 2 * 1024 * 1024) {
        return ['path' => '', 'error' => 'The image must be 2 MB or smaller.'];
    }

    // Only allow jpg, jpeg and png
    $filename = basename($_FILES[$field]['name']);
    $allowfile = ['jpg', 'jpeg', 'png'];
    $filetype = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    if (!in_array($filetype, $allowfile)) {
        return ['path' => '', 'error' => 'Only JPG, JPEG and PNG images are allowed.'];
    }

    // Make sure it really is an image and not just a renamed file
    if (getimagesize($_FILES[$field]['tmp_name']) === false) {
        return ['path' => '', 'error' => 'That file is not a valid image.'];
    }

    // Give it a new unique name so two users uploading "photo.jpg" don't overwrite each other
    $newname = $prefix . '_' . time() . '_' . rand(1000, 9999) . '.' . $filetype;
    $targetfilepath = 'uploads/' . $newname;   // this is what we save in the database

    // __DIR__ is the includes/ folder, so go up one level to reach uploads/
    if (move_uploaded_file($_FILES[$field]['tmp_name'], __DIR__ . '/../' . $targetfilepath)) {
        return ['path' => $targetfilepath, 'error' => ''];
    }

    return ['path' => '', 'error' => 'Could not save the image. Check that the uploads folder exists.'];
}


// Delete an uploaded file (used when the database insert fails after the upload,
// or when a user replaces their photo).
// Only files inside uploads/ are ever deleted, so the sample photos in assets/img/ are safe.
function delete_upload($path) {
    if ($path != '' && strpos($path, 'uploads/') === 0 && file_exists(__DIR__ . '/../' . $path)) {
        unlink(__DIR__ . '/../' . $path);
    }
}
