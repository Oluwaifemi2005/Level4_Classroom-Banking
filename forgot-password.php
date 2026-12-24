<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/rate_limiter.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/password_reset.php';

$error = '';
$successMessage = '';
$email = '';

$genericSuccessMessage = 'If an account exists with that email address, a password reset link will be sent.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Verify CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        die('Invalid request. Please refresh the page and try again.');
    }

    // 2. Retrieve submitted email safely.
    $emailInput = $_POST['email'] ?? '';

    if (!is_string($emailInput)) {
        die('Invalid form data.');
    }

    // 3. Normalize and validate email using existing helpers.
    $email = normalizeEmail($emailInput);

    if (!isValidEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        $clientIp = getClientIpAddress();

        // 4. Enforce fail-closed Redis rate limits (3/15m per email+IP, 15/15m per IP).
        $rateLimit = consumePasswordResetRateLimit($clientIp, $email);

        if (!$rateLimit['allowed']) {
            if ($rateLimit['reason'] === 'unavailable') {
                // Fail closed when Redis is unavailable rather than allowing unlimited reset emails.
                $error = 'Password reset is temporarily unavailable. Please try again later.';
            } else {
                // Return the same generic response when rate-limited to avoid account enumeration.
                $successMessage = $genericSuccessMessage;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $email = '';
            }
        } else {
            // Confirm configured APP_URL is valid before generating any reset token.
            if (getConfiguredAppUrl() === null) {
                error_log('Classroom Bank PasswordReset [config] APP_URL is missing or invalid.');
                $error = 'Password reset is temporarily unavailable. Please try again later.';
            } else {
                // 5. Look up account (supports both customer and admin roles).
                $stmt = $conn->prepare(
                    "SELECT id, first_name, email
                     FROM users
                     WHERE email = ?
                     LIMIT 1"
                );
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($user) {
                    try {
                        // 6. Lock user row, invalidate prior unused tokens, insert hashed token, and commit BEFORE SMTP.
                        $rawToken = createPasswordResetToken($conn, (int) $user['id']);
                        $resetUrl = buildPasswordResetUrl($rawToken);

                        if ($resetUrl !== null) {
                            $emailContent = buildPasswordResetEmailContent(
                                (string) $user['first_name'],
                                $resetUrl
                            );

                            // 7. Attempt SMTP delivery outside the database transaction.
                            $sendResult = sendEmail(
                                (string) $user['email'],
                                (string) $user['first_name'],
                                $emailContent['subject'],
                                $emailContent['html'],
                                $emailContent['text']
                            );

                            if (!$sendResult['success']) {
                                error_log('Classroom Bank PasswordReset [email] Reset email delivery failed.');
                            }
                        }
                    } catch (Throwable $e) {
                        // Already logged sanitized details; do not expose internal errors or account existence.
                        error_log('Classroom Bank PasswordReset [request] Reset request processing failed (' . get_class($e) . ').');
                    }
                }

                // Always display the same generic response regardless of whether the account exists.
                $successMessage = $genericSuccessMessage;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $email = '';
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
    <title>Forgot Password | Classroom Bank</title>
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
                <h2 class="cb-auth-headline">Recover access to your account securely.</h2>
                <p class="cb-auth-lead">
                    Enter your registered email address and we will send a single-use password reset link if an account matches.
                </p>

                <ul class="cb-auth-features">
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Single-use reset links valid for 30 minutes</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Previous unused links are automatically invalidated</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Protected by CSRF and request rate limiting</span>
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

                <h1 class="cb-auth-title">Forgot Password</h1>
                <p class="cb-auth-subtitle">Enter your email address to request a password reset link.</p>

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

                <?php if ($successMessage !== ''): ?>
                    <div class="cb-alert cb-alert-success" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></div>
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

                    <button type="submit" class="cb-btn cb-btn-primary cb-btn-lg w-100 mt-1">
                        <span>Send Reset Link</span>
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
            </div>
        </main>
    </div>

</body>
</html>
