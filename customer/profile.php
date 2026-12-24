
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated customers can access this page.
$user = requireAuth('customer');

$success = '';
$error = '';

// Retrieve the customer's account information.
$stmt = $conn->prepare(
    "SELECT account_number
     FROM accounts
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $user['id']);
$stmt->execute();

$result = $stmt->get_result();
$account = $result->fetch_assoc();

$stmt->close();

// Stop if the customer has no bank account.
if (!$account) {
    http_response_code(404);
    exit('Bank account not found.');
}




// Handle profile update.
if ($_SERVER['REQUEST_METHOD'] === 'POST'  &&
    !isset($_POST['upload_photo'])) {

    // Validate CSRF token.
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid request. Please try again.';
    } else {

        $firstName = cleanName($_POST['first_name'] ?? '');
        $lastName = cleanName($_POST['last_name'] ?? '');

        if (!isValidName($firstName)) {
            $error = 'First name must contain at least 3 characters.';
        } elseif (!isValidName($lastName)) {
            $error = 'Last name must contain at least 3 characters.';
        } else {

            $updateStmt = $conn->prepare(
                "UPDATE users
                 SET first_name = ?, last_name = ?
                 WHERE id = ?"
            );

            $updateStmt->bind_param(
                "ssi",
                $firstName,
                $lastName,
                $user['id']
            );

            $updateStmt->execute();
            $updateStmt->close();

            $success = 'Profile updated successfully.';

            // Update the current user data for immediate display.
            $user['first_name'] = $firstName;
            $user['last_name'] = $lastName;
        }
    }
}


$photoSuccess = '';
$photoError = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['upload_photo'])
) {
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $photoError = 'Invalid request. Please try again.';
    } else {
        if (!isset($_FILES['photo'])) {
            $photoError = 'No photo was received.';
        } elseif ($_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
            $photoError = 'Please select a photo.';
        } elseif ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            $photoError = 'The photo upload failed. Please try again.';
        } else {
            if ($_FILES['photo']['size'] > 2000000) {
                $photoError = 'Photo must not exceed 2 MB.';
            } else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);

                $mimeType = finfo_file(
                    $finfo,
                    $_FILES['photo']['tmp_name']
                );

                finfo_close($finfo);

                $allowedTypes = [
                    'image/png' => 'png',
                    'image/jpeg' => 'jpg'
                ];

                if (!isset($allowedTypes[$mimeType])) {
                    $photoError = 'Only PNG and JPEG images are allowed.';
                } else {
                    $extension = $allowedTypes[$mimeType];

                    $filename = bin2hex(random_bytes(16)) . '.' . $extension;

                    $uploadDirectory = __DIR__ . '/../uploads/';

                    $destination = $uploadDirectory . $filename;

                    if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                        $photoError = 'Photo upload directory is unavailable.';
                    } elseif (!move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
                        $photoError = 'Unable to save your photo. Please try again.';
                    } else {
                        $oldPhoto = $user['photo'] ?? null;
                        $updatePhotoStmt = $conn->prepare(
                            "UPDATE users
                            SET photo = ?
                            WHERE id = ?"
                        );

                        $updatePhotoStmt->bind_param(
                            "si",
                            $filename,
                            $user['id']
                        );

                        try {
                            $updatePhotoStmt->execute();
                            $updatePhotoStmt->close();

                            // Update the current user data for immediate display.
                            $user['photo'] = $filename;

                            $photoSuccess = 'Profile photo updated successfully.';
                            if (
                                $oldPhoto &&
                                basename($oldPhoto) === $oldPhoto &&
                                preg_match('/\A[a-f0-9]{32}\.(png|jpg)\z/', $oldPhoto)
                            ) {
                                $oldPhotoPath = $uploadDirectory . $oldPhoto;

                                if (is_file($oldPhotoPath)) {
                                    unlink($oldPhotoPath);
                                }
                            }

                        } catch (mysqli_sql_exception $e) {
                            // Remove the uploaded file if the database update fails.
                            if (is_file($destination)) {
                                unlink($destination);
                            }

                            error_log($e->getMessage());

                            $photoError = 'Unable to save your photo. Please try again.';
                        }
                    }
                }
            }
        }
    }
}


?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>
<body>
    <?php
    $pageTitle = 'My Profile';
    $pageSubtitle = 'Manage your personal details and profile photo';
    $activePage = 'profile.php';
    require_once __DIR__ . '/../components/customer_nav.php';
    ?>

    <section class="cb-card mb-4">
        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-4">
            <?php if (!empty($user['photo'])): ?>
                <img
                    src="../uploads/<?= htmlspecialchars($user['photo'], ENT_QUOTES, 'UTF-8') ?>"
                    alt="Profile Photo"
                    class="cb-avatar-xl"
                >
            <?php else: ?>
                <img
                    src="../assets/default-avatar.svg"
                    alt="Default Profile Photo"
                    class="cb-avatar-xl"
                >
            <?php endif; ?>

            <div class="flex-grow-1">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 fw-bold" style="font-size: 1.35rem; letter-spacing: -0.02em;">
                        <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES, 'UTF-8') ?>
                    </h2>
                    <span class="cb-badge cb-badge-success">Customer</span>
                </div>
                <p class="mb-2" style="color: var(--cb-text-muted); font-size: 0.92rem;">
                    <?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>
                </p>
                <div class="cb-account-pill mt-0">
                    <span>Account Number:</span>
                    <strong><?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <button
                        type="button"
                        class="cb-copy-btn"
                        data-copy-text="<?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="Copy account number"
                    >
                        Copy
                    </button>
                </div>
            </div>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-lg-7">
            <section class="cb-card h-100">
                <div class="cb-card-header">
                    <div>
                        <h2 class="cb-card-title">Personal Information</h2>
                        <p class="cb-card-subtitle">Your current account holder details</p>
                    </div>
                </div>

                <div class="cb-kv-list mb-4">
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">First Name</span>
                        <span class="cb-kv-value"><?= htmlspecialchars($user['first_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">Last Name</span>
                        <span class="cb-kv-value"><?= htmlspecialchars($user['last_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">Email Address</span>
                        <span class="cb-kv-value"><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">Account Number</span>
                        <span class="cb-kv-value cb-mono"><?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>

                <details class="cb-details"<?= ($success || $error) ? ' open' : '' ?>>
                    <summary>Edit Personal Information</summary>
                    <div class="cb-details-body">
                        <?php if ($success): ?>
                            <div class="cb-alert cb-alert-success" role="status">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                    <polyline points="22 4 12 14.01 9 11.01"/>
                                </svg>
                                <div><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="cb-alert cb-alert-danger" role="alert">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="12" x2="12" y1="8" y2="12"/>
                                    <line x1="12" x2="12.01" y1="16" y2="16"/>
                                </svg>
                                <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" class="d-flex flex-column gap-3">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                            >

                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <label for="first_name" class="cb-form-label">First Name</label>
                                    <input
                                        type="text"
                                        id="first_name"
                                        name="first_name"
                                        class="cb-form-control"
                                        value="<?= htmlspecialchars($user['first_name'], ENT_QUOTES, 'UTF-8') ?>"
                                        required
                                    >
                                </div>

                                <div class="col-sm-6">
                                    <label for="last_name" class="cb-form-label">Last Name</label>
                                    <input
                                        type="text"
                                        id="last_name"
                                        name="last_name"
                                        class="cb-form-control"
                                        value="<?= htmlspecialchars($user['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                                        required
                                    >
                                </div>
                            </div>

                            <div>
                                <button type="submit" class="cb-btn cb-btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </details>
            </section>
        </div>

        <div class="col-lg-5">
            <section class="cb-card h-100">
                <div class="cb-card-header">
                    <div>
                        <h2 class="cb-card-title">Update Profile Photo</h2>
                        <p class="cb-card-subtitle">Upload a PNG or JPEG photo (maximum 2 MB)</p>
                    </div>
                </div>

                <?php if ($photoSuccess): ?>
                    <div class="cb-alert cb-alert-success" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div><?= htmlspecialchars($photoSuccess, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($photoError): ?>
                    <div class="cb-alert cb-alert-danger" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" x2="12" y1="8" y2="12"/>
                            <line x1="12" x2="12.01" y1="16" y2="16"/>
                        </svg>
                        <div><?= htmlspecialchars($photoError, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" class="d-flex flex-column gap-3">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div>
                        <label for="photo" class="cb-form-label">Choose a profile photo</label>
                        <input
                            type="file"
                            name="photo"
                            id="photo"
                            class="form-control cb-form-control"
                            accept="image/png, image/jpeg"
                            required
                        >
                        <div class="cb-form-hint" id="cbPhotoFilename">
                            Only PNG and JPEG images up to 2 MB are accepted.
                        </div>
                    </div>

                    <div>
                        <button type="submit" name="upload_photo" class="cb-btn cb-btn-accent w-100">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" x2="12" y1="3" y2="15"/>
                            </svg>
                            <span>Upload Photo</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>
</html>
