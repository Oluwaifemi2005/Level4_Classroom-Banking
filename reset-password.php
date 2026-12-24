<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/password_reset.php';

// Security headers: prevent reset-token leakage via Referer or browser/proxy caches.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$errors = [];
$tokenValid = false;

// Step 1: Token-cleaning flow — capture URL token into session and redirect to a clean URL.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['token'])) {
    $incomingToken = is_string($_GET['token']) ? trim($_GET['token']) : '';

    if (isValidPasswordResetTokenFormat($incomingToken)) {
        $_SESSION['password_reset_token'] = $incomingToken;
    } else {
        unset($_SESSION['password_reset_token']);
    }

    header('Location: reset-password.php');
    exit;
}

// Step 2: Revalidate the session-held token against MySQL (unused + unexpired).
$sessionToken = is_string($_SESSION['password_reset_token'] ?? null)
    ? $_SESSION['password_reset_token']
    : '';

if ($sessionToken !== '' && findActivePasswordResetByRawToken($conn, $sessionToken) !== null) {
    $tokenValid = true;
} else {
    unset($_SESSION['password_reset_token']);
    $tokenValid = false;
}

// Step 3: Process password reset form submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Verify CSRF token.
    $submittedCsrf = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedCsrf) ||
        !hash_equals($_SESSION['csrf_token'], $submittedCsrf)
    ) {
        die('Invalid request. Please refresh the page and try again.');
    }

    // 2. Ensure the session token is still valid before processing inputs.
    if (!$tokenValid) {
        $errors[] = 'This password reset link is invalid or has expired. Please request a new reset link.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!is_string($password) || !is_string($confirmPassword)) {
            die('Invalid form data.');
        }

        // 3. Validate password strength and confirmation using existing helpers.
        if (!isStrongPassword($password)) {
            $errors[] = 'Password must contain at least 8 characters, including uppercase, lowercase, a number and a special character.';
        }

        if (!passwordsMatch($password, $confirmPassword)) {
            $errors[] = 'Passwords do not match.';
        }

        // 4. Atomically revalidate token, update password, increment session_version, and mark tokens used.
        if (empty($errors)) {
            $result = completePasswordReset($conn, $sessionToken, $password);

            if ($result['success']) {
                // Remove temporary reset token and ensure the user is not auto-logged in.
                unset(
                    $_SESSION['password_reset_token'],
                    $_SESSION['user_id'],
                    $_SESSION['session_version'],
                    $_SESSION['last_activity']
                );

                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['password_reset_success'] = 'Your password has been reset successfully. Please log in with your new password.';

                header('Location: login.php?reset=success');
                exit;
            }

            if ($result['reason'] === 'invalid_or_expired') {
                unset($_SESSION['password_reset_token']);
                $tokenValid = false;
            } else {
                $errors[] = 'Unable to reset your password right now. Please try again.';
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
    <meta name="referrer" content="no-referrer">
    <title>Reset Password | Classroom Bank</title>
    <?php
    $assetPrefix = '';
    require_once __DIR__ . '/components/layout_head.php';
    ?>
</head>
<body>

    <div class="cb-auth-shell">
        <aside class="cb-auth-aside">
            <a href="login.php" class="cb-brand">
                <span class="cb-brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18"/>
                        <path d="M5 21V10"/>
                        <path d="M19 21V10"/>
                        <path d="M9 21V10"/>
                        <path d="M15 21V10"/>
                        <path d="M2 10l10-7 10 7"/>
                    </svg>
                </span>
                <span class="cb-brand-text">
                    <span class="cb-brand-name">Classroom Bank</span>
                    <span class="cb-brand-tag">Digital Banking</span>
                </span>
            </a>

            <div class="cb-auth-aside-content">
                <h2 class="cb-auth-headline">Set a strong new password.</h2>
                <p class="cb-auth-lead">
                    Choose a unique password you have not used before. Resetting your password signs out all existing sessions for your security.
                </p>

                <ul class="cb-auth-features">
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Minimum 8 characters with mixed case, number &amp; symbol</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Existing active sessions are automatically revoked</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Each reset link works only once</span>
                    </li>
                </ul>
            </div>

            <div class="cb-auth-footer-note">
                Classroom Bank &middot; Account Security &amp; Recovery
            </div>
        </aside>

        <main class="cb-auth-main">
            <div class="cb-auth-card">
                <div class="cb-auth-mobile-brand align-items-center gap-2">
                    <span class="cb-brand-mark" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 21h18"/>
                            <path d="M5 21V10"/>
                            <path d="M19 21V10"/>
                            <path d="M9 21V10"/>
                            <path d="M15 21V10"/>
                            <path d="M2 10l10-7 10 7"/>
                        </svg>
                    </span>
                    <span class="fw-bold fs-5" style="color: var(--cb-primary);">Classroom Bank</span>
                </div>

                <h1 class="cb-auth-title">Reset Your Password</h1>

                <?php if (!$tokenValid): ?>
                    <p class="cb-auth-subtitle">We could not verify your password reset link.</p>

                    <div class="cb-alert cb-alert-danger" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" x2="12" y1="8" y2="12"/>
                            <line x1="12" x2="12.01" y1="16" y2="16"/>
                        </svg>
                        <div>
                            This password reset link is invalid or has expired. Please request a new reset link.
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2 mt-3">
                        <a href="forgot-password.php" class="cb-btn cb-btn-primary cb-btn-lg w-100">
                            <span>Request New Reset Link</span>
                        </a>
                        <a href="login.php" class="cb-btn cb-btn-outline w-100">
                            <span>Back to Login</span>
                        </a>
                    </div>
                <?php else: ?>
                    <p class="cb-auth-subtitle">Enter and confirm your new password below.</p>

                    <?php if (!empty($errors)): ?>
                        <div class="cb-alert cb-alert-danger" role="alert">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" x2="12" y1="8" y2="12"/>
                                <line x1="12" x2="12.01" y1="16" y2="16"/>
                            </svg>
                            <div>
                                <strong>Please review the following:</strong>
                                <ul>
                                    <?php foreach ($errors as $error): ?>
                                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form action="" method="POST" class="d-flex flex-column gap-3">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <div>
                            <label for="password" class="cb-form-label">New Password</label>
                            <div class="cb-password-field">
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    class="cb-form-control cb-password-input"
                                    placeholder="Create a strong new password"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cb-password-toggle"
                                    data-password-toggle="password"
                                    data-label-show="Show new password"
                                    data-label-hide="Hide new password"
                                    aria-label="Show new password"
                                    aria-controls="password"
                                    aria-pressed="false"
                                >
                                    <svg class="cb-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    <svg class="cb-eye-hide d-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                        <line x1="2" x2="22" y1="2" y2="22"/>
                                    </svg>
                                </button>
                            </div>
                            <div class="cb-form-hint">
                                At least 8 characters with uppercase, lowercase, a number and a special character.
                            </div>
                        </div>

                        <div>
                            <label for="confirm_password" class="cb-form-label">Confirm New Password</label>
                            <div class="cb-password-field">
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    class="cb-form-control cb-password-input"
                                    placeholder="Re-enter your new password"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cb-password-toggle"
                                    data-password-toggle="confirm_password"
                                    data-label-show="Show confirm new password"
                                    data-label-hide="Hide confirm new password"
                                    aria-label="Show confirm new password"
                                    aria-controls="confirm_password"
                                    aria-pressed="false"
                                >
                                    <svg class="cb-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    <svg class="cb-eye-hide d-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                        <line x1="2" x2="22" y1="2" y2="22"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="cb-btn cb-btn-primary cb-btn-lg w-100 mt-1">
                            <span>Reset Password</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="5" x2="19" y1="12" y2="12"/>
                                <polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </button>
                    </form>

                    <p class="text-center mt-4 mb-0" style="font-size: 0.9rem; color: var(--cb-text-muted);">
                        Remember your password?
                        <a href="login.php" class="fw-semibold" style="color: var(--cb-primary);">Back to Login</a>
                    </p>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
