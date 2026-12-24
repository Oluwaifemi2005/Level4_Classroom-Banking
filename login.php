<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/rate_limiter.php';

$error = '';
$email = '';
$resetSuccess = '';

// Consume one-time password-reset success flash from session only (never trust query param alone).
if (
    isset($_SESSION['password_reset_success']) &&
    is_string($_SESSION['password_reset_success']) &&
    trim($_SESSION['password_reset_success']) !== ''
) {
    $resetSuccess = $_SESSION['password_reset_success'];
    unset($_SESSION['password_reset_success']);
}

// if (empty($_SESSION['csrf_token'])) {
//     $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
// }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Verify CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        die('Invalid request. Please refresh the page and try again.');
    }

    // 2. Retrieve submitted values.
    $emailInput = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!is_string($emailInput) || !is_string($password)) {
        die('Invalid form data.');
    }

    // 3. Normalize email.
    $email = normalizeEmail($emailInput);
    $clientIp = getClientIpAddress();

    // 3b. Enforce Redis login rate limits (fails open if Redis is unavailable).
    $rateLimit = checkLoginRateLimit($clientIp, $email);

    if (!$rateLimit['allowed']) {
        $error = $rateLimit['message'];
    } else {
        // 4. Look up the customer.
        $stmt = $conn->prepare(
            "SELECT id, password_hash, role, session_version
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        $stmt->close();

        // 5. Verify credentials.
        if ($user && password_verify($password, $user['password_hash'])) {

            // Clear the Account + IP failed attempt counter after successful login.
            clearLoginRateLimit($clientIp, $email);

            // Prevent session fixation.
            session_regenerate_id(true);

            // Store the authenticated user's ID.
            $_SESSION['user_id'] = (int) $user['id'];

            // Store the user's current session version.
            $_SESSION['session_version'] = (int) $user['session_version'];

            // Track activity for session expiry.
            $_SESSION['last_activity'] = time();

            // Generate a fresh CSRF token.
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            // Redirect according to the database role.
            if ($user['role'] === 'admin') {
                header('Location: admin/dashboard.php');
                exit;
            }

            header('Location: customer/dashboard.php');
            exit;

        } else {
            // Atomically record failed attempt (including nonexistent emails).
            $attemptStatus = recordFailedLoginAttempt($clientIp, $email);

            if ($attemptStatus['blocked']) {
                $error = $attemptStatus['message'];
            } else {
                // Same message whether email or password is incorrect.
                $error = 'Invalid email or password.';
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
    <title>Login | Classroom Bank</title>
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
                <h2 class="cb-auth-headline">Simple, secure everyday banking.</h2>
                <p class="cb-auth-lead">
                    Sign in to check your balance, fund your account via Paystack, send transfers and review your transaction history.
                </p>

                <ul class="cb-auth-features">
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Instant account-to-account transfers</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Verified Paystack account funding</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Complete transaction history &amp; profile control</span>
                    </li>
                </ul>
            </div>

            <div class="cb-auth-footer-note">
                Classroom Bank &middot; Protected session authentication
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

                <h1 class="cb-auth-title">Welcome Back</h1>
                <p class="cb-auth-subtitle">Login to access your bank account.</p>

                <?php if ($resetSuccess !== ''): ?>
                    <div class="cb-alert cb-alert-success" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div><?= htmlspecialchars($resetSuccess, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="cb-alert cb-alert-danger" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" x2="12" y1="8" y2="12"/>
                            <line x1="12" x2="12.01" y1="16" y2="16"/>
                        </svg>
                        <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="d-flex flex-column gap-3">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div>
                        <label for="email" class="cb-form-label">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="cb-form-control"
                            placeholder="you@example.com"
                            autocomplete="email"
                            value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>

                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label for="password" class="cb-form-label mb-0">Password</label>
                            <a href="forgot-password.php" class="fw-semibold" style="font-size: 0.84rem; color: var(--cb-primary);">Forgot password?</a>
                        </div>
                        <div class="cb-password-field">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="cb-form-control cb-password-input"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                class="cb-password-toggle"
                                data-password-toggle="password"
                                data-label-show="Show password"
                                data-label-hide="Hide password"
                                aria-label="Show password"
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
                    </div>

                    <button type="submit" class="cb-btn cb-btn-primary cb-btn-lg w-100 mt-1">
                        <span>Login to Account</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" x2="19" y1="12" y2="12"/>
                            <polyline points="12 5 19 12 12 19"/>
                        </svg>
                    </button>
                </form>

                <p class="text-center mt-4 mb-0" style="font-size: 0.9rem; color: var(--cb-text-muted);">
                    Don't have an account?
                    <a href="register.php" class="fw-semibold" style="color: var(--cb-primary);">Create an account</a>
                </p>
            </div>
        </main>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
