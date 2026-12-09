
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
    <title>My Profile</title>
</head>
<body>

    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>My Profile</h1>

    <h3>Personal Information</h3>

    <p>
        <strong>First Name:</strong>
        <?= htmlspecialchars($user['first_name']) ?>
    </p>

    <p>
        <strong>Last Name:</strong>
        <?= htmlspecialchars($user['last_name']) ?>
    </p>

    <p>
        <strong>Email:</strong>
        <?= htmlspecialchars($user['email']) ?>
    </p>

    <p>
        <strong>Account Number:</strong>
        <?= htmlspecialchars($account['account_number']) ?>
    </p>


    
<details>
    <summary>Edit Personal Information</summary>

    <?php if ($success): ?>
        <p style="color: green;">
            <?= htmlspecialchars($success) ?>
        </p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p style="color: red;">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >

        <label for="first_name">First Name</label><br>
        <input
            type="text"
            id="first_name"
            name="first_name"
            value="<?= htmlspecialchars($user['first_name']) ?>"
            required
        >

        <br><br>

        <label for="last_name">Last Name</label><br>
        <input
            type="text"
            id="last_name"
            name="last_name"
            value="<?= htmlspecialchars($user['last_name']) ?>"
            required
        >

        <br><br>

        <button type="submit">Save Changes</button>

    </form>
</details>

<h3>Update Profile Photo</h3>

<form method="POST" enctype="multipart/form-data">
<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
>

<label for="photo">Choose a profile photo:</label>

<input
    type="file"
    name="photo"
    id="photo"
    accept="image/png, image/jpeg"
    required
>

<button type="submit" name="upload_photo">
    Upload Photo
</button>
</form>

    <h3>Profile Photo</h3>
    <?php if ($photoSuccess): ?>
    <p style="color: green;">
        <?= htmlspecialchars($photoSuccess) ?>
    </p>
    <?php endif; ?>

    <?php if ($photoError): ?>
        <p style="color: red;">
            <?= htmlspecialchars($photoError) ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($user['photo'])): ?>

        <img
            src="../uploads/<?= htmlspecialchars($user['photo']) ?>"
            alt="Profile Photo"
            width="150"
        >

    <?php else: ?>

        <img
            src="../assets/default-avatar.svg"
            alt="Default Profile Photo"
            width="150"
        >

    <?php endif; ?>

</body>
</html>
