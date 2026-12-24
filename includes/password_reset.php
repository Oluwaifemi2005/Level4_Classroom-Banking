<?php

/**
 * Reusable password-reset token and email-content helpers for Classroom Bank.
 *
 * Security rules:
 * - Raw tokens are generated via random_bytes(32) (64 hex chars) and never stored in MySQL.
 * - Only SHA-256 token hashes are stored in password_resets.
 * - Expiry (30 minutes) is calculated strictly using MySQL NOW().
 * - InnoDB transactions lock the user row (FOR UPDATE) to prevent concurrent token races,
 *   and commit BEFORE any SMTP call is attempted.
 * - Never logs raw tokens, reset URLs, or email contents.
 */

if (!defined('PASSWORD_RESET_EXPIRY_MINUTES')) {
    define('PASSWORD_RESET_EXPIRY_MINUTES', 30);
}

/**
 * Generate a 64-character hexadecimal cryptographically secure reset token.
 */
function generateRawPasswordResetToken(): string
{
    return bin2hex(random_bytes(32));
}

/**
 * Compute the SHA-256 hash stored in password_resets.token_hash.
 */
function hashPasswordResetToken(string $rawToken): string
{
    return hash('sha256', $rawToken);
}

/**
 * Validate that a raw reset token is strictly 64 hexadecimal characters.
 */
function isValidPasswordResetTokenFormat(string $rawToken): bool
{
    return preg_match('/\A[a-f0-9]{64}\z/', $rawToken) === 1;
}

/**
 * Look up an unused, unexpired password-reset record by raw token (hashed via SHA-256).
 * Uses MySQL NOW() for expiry evaluation.
 */
function findActivePasswordResetByRawToken(mysqli $conn, string $rawToken): ?array
{
    if (!isValidPasswordResetTokenFormat($rawToken)) {
        return null;
    }

    $tokenHash = hashPasswordResetToken($rawToken);

    $stmt = $conn->prepare(
        "SELECT id, user_id, expires_at, used_at
         FROM password_resets
         WHERE token_hash = ?
           AND used_at IS NULL
           AND expires_at > NOW()
         LIMIT 1"
    );
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

/**
 * Atomically revalidate the reset token under InnoDB row locks (users -> password_resets),
 * update users.password_hash, increment users.session_version by 1, mark the token and
 * all other unused reset tokens for that user as used, and commit.
 *
 * Locking order matches createPasswordResetToken() (users first, then password_resets)
 * to prevent deadlocks and race conditions across concurrent requests.
 *
 * @return array{success: bool, reason: string, user_id: ?int}
 */
function completePasswordReset(mysqli $conn, string $rawToken, string $newPassword): array
{
    if (!isValidPasswordResetTokenFormat($rawToken)) {
        return [
            'success' => false,
            'reason' => 'invalid_or_expired',
            'user_id' => null,
        ];
    }

    $tokenHash = hashPasswordResetToken($rawToken);

    // Quick pre-lookup to obtain user_id for deadlock-safe lock ordering.
    $lookupStmt = $conn->prepare(
        "SELECT user_id
         FROM password_resets
         WHERE token_hash = ?
         LIMIT 1"
    );
    $lookupStmt->bind_param("s", $tokenHash);
    $lookupStmt->execute();
    $lookupRow = $lookupStmt->get_result()->fetch_assoc();
    $lookupStmt->close();

    if (!$lookupRow) {
        return [
            'success' => false,
            'reason' => 'invalid_or_expired',
            'user_id' => null,
        ];
    }

    $userId = (int) $lookupRow['user_id'];

    // Hash password outside the DB transaction to keep lock duration minimal.
    $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);

    try {
        $conn->begin_transaction();

        // 1. Lock the user row first (consistent lock order with createPasswordResetToken).
        $userLockStmt = $conn->prepare(
            "SELECT id, session_version
             FROM users
             WHERE id = ?
             LIMIT 1
             FOR UPDATE"
        );
        $userLockStmt->bind_param("i", $userId);
        $userLockStmt->execute();
        $lockedUser = $userLockStmt->get_result()->fetch_assoc();
        $userLockStmt->close();

        if (!$lockedUser) {
            throw new RuntimeException('User record not found during password reset.');
        }

        // 2. Lock and revalidate the password-reset row atomically using MySQL time.
        $resetLockStmt = $conn->prepare(
            "SELECT id, user_id, used_at, (expires_at > NOW()) AS is_unexpired
             FROM password_resets
             WHERE token_hash = ?
               AND user_id = ?
             LIMIT 1
             FOR UPDATE"
        );
        $resetLockStmt->bind_param("si", $tokenHash, $userId);
        $resetLockStmt->execute();
        $lockedReset = $resetLockStmt->get_result()->fetch_assoc();
        $resetLockStmt->close();

        if (
            !$lockedReset ||
            $lockedReset['used_at'] !== null ||
            (int) $lockedReset['is_unexpired'] !== 1
        ) {
            $conn->rollback();
            return [
                'success' => false,
                'reason' => 'invalid_or_expired',
                'user_id' => null,
            ];
        }

        // 3. Update password_hash and increment session_version by exactly 1.
        $updateUserStmt = $conn->prepare(
            "UPDATE users
             SET password_hash = ?,
                 session_version = session_version + 1
             WHERE id = ?"
        );
        $updateUserStmt->bind_param("si", $newPasswordHash, $userId);
        $updateUserStmt->execute();

        if ($updateUserStmt->affected_rows !== 1) {
            $updateUserStmt->close();
            throw new RuntimeException('Failed to update user password.');
        }
        $updateUserStmt->close();

        // 4. Mark this token and all other unused reset tokens for this user as used.
        $markUsedStmt = $conn->prepare(
            "UPDATE password_resets
             SET used_at = NOW()
             WHERE user_id = ?
               AND used_at IS NULL"
        );
        $markUsedStmt->bind_param("i", $userId);
        $markUsedStmt->execute();

        if ($markUsedStmt->affected_rows < 1) {
            $markUsedStmt->close();
            throw new RuntimeException('Failed to mark password reset token as used.');
        }
        $markUsedStmt->close();

        // 5. Commit all changes together.
        $conn->commit();

        return [
            'success' => true,
            'reason' => 'ok',
            'user_id' => $userId,
        ];
    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log('Classroom Bank PasswordReset [rollback] Rollback failed (' . get_class($rollbackError) . ').');
        }

        error_log('Classroom Bank PasswordReset [complete_reset] Password reset transaction failed (' . get_class($e) . ').');

        return [
            'success' => false,
            'reason' => 'error',
            'user_id' => null,
        ];
    }
}

/**
 * Atomically lock the user row, invalidate previous unused reset tokens,
 * insert a new 30-minute hashed token, and commit before returning the raw token.
 *
 * @throws Throwable If the transaction fails (rolled back cleanly before rethrowing).
 */
function createPasswordResetToken(mysqli $conn, int $userId): string
{
    $rawToken = generateRawPasswordResetToken();
    $tokenHash = hashPasswordResetToken($rawToken);
    $expiryMinutes = PASSWORD_RESET_EXPIRY_MINUTES;

    try {
        $conn->begin_transaction();

        // Lock the user row to serialize concurrent reset requests for the same account.
        $lockStmt = $conn->prepare(
            "SELECT id
             FROM users
             WHERE id = ?
             FOR UPDATE"
        );
        $lockStmt->bind_param("i", $userId);
        $lockStmt->execute();
        $lockedUser = $lockStmt->get_result()->fetch_assoc();
        $lockStmt->close();

        if (!$lockedUser) {
            throw new RuntimeException('User record not found during password reset token creation.');
        }

        // Invalidate all previous unused reset tokens for this user.
        $invalidateStmt = $conn->prepare(
            "UPDATE password_resets
             SET used_at = NOW()
             WHERE user_id = ?
               AND used_at IS NULL"
        );
        $invalidateStmt->bind_param("i", $userId);
        $invalidateStmt->execute();
        $invalidateStmt->close();

        // Store only the SHA-256 hash with a 30-minute expiry using MySQL time.
        $insertStmt = $conn->prepare(
            "INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))"
        );
        $insertStmt->bind_param("isi", $userId, $tokenHash, $expiryMinutes);
        $insertStmt->execute();
        $insertStmt->close();

        $conn->commit();

        return $rawToken;
    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log('Classroom Bank PasswordReset [rollback] Rollback failed (' . get_class($rollbackError) . ').');
        }

        error_log('Classroom Bank PasswordReset [create_token] Token persistence failed (' . get_class($e) . ').');
        throw $e;
    }
}

/**
 * Construct the password-reset link strictly from configured APP_URL (never HTTP_HOST).
 */
function buildPasswordResetUrl(string $rawToken): ?string
{
    $appUrl = getConfiguredAppUrl();

    if ($appUrl === null) {
        return null;
    }

    return $appUrl . '/reset-password.php?token=' . rawurlencode($rawToken);
}

/**
 * Build branded HTML and plain-text email bodies for a password-reset link.
 *
 * @return array{subject: string, html: string, text: string}
 */
function buildPasswordResetEmailContent(string $firstName, string $resetUrl): array
{
    $safeName = trim($firstName) !== '' ? trim($firstName) : 'Customer';
    $escapedName = htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8');
    $escapedUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
    $expiryMinutes = PASSWORD_RESET_EXPIRY_MINUTES;

    $subject = 'Classroom Bank — Password Reset Request';

    $html = '<!DOCTYPE html>'
        . '<html lang="en"><body style="margin:0;padding:24px;background-color:#F5F7F6;font-family:Arial,Helvetica,sans-serif;color:#17221E;">'
        . '<div style="max-width:560px;margin:0 auto;background:#FFFFFF;border:1px solid #E6EBE8;border-radius:14px;overflow:hidden;">'
        . '<div style="background:#064E3B;padding:22px 28px;color:#FFFFFF;">'
        . '<h1 style="margin:0;font-size:20px;font-weight:700;">Classroom Bank</h1>'
        . '</div>'
        . '<div style="padding:28px;">'
        . '<p style="margin:0 0 14px;font-size:15px;">Hello ' . $escapedName . ',</p>'
        . '<p style="margin:0 0 16px;font-size:15px;line-height:1.55;">We received a request to reset the password for your Classroom Bank account.</p>'
        . '<p style="margin:24px 0;">'
        . '<a href="' . $escapedUrl . '" style="display:inline-block;background:#064E3B;color:#FFFFFF;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:10px;font-size:15px;">Reset Your Password</a>'
        . '</p>'
        . '<p style="margin:0 0 12px;font-size:14px;color:#5C6B64;line-height:1.55;">This link will expire in <strong>' . $expiryMinutes . ' minutes</strong> and can only be used <strong>once</strong>.</p>'
        . '<p style="margin:0 0 14px;font-size:13px;color:#5C6B64;line-height:1.5;word-break:break-all;">If the button above does not work, copy and paste this link into your browser:<br>' . $escapedUrl . '</p>'
        . '<p style="margin:18px 0 0;font-size:13px;color:#75817B;line-height:1.5;">If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.</p>'
        . '</div>'
        . '</div>'
        . '</body></html>';

    $text = "Hello {$safeName},\n\n"
        . "We received a request to reset the password for your Classroom Bank account.\n\n"
        . "Use the link below to reset your password:\n"
        . "{$resetUrl}\n\n"
        . "This link will expire in {$expiryMinutes} minutes and can only be used once.\n\n"
        . "If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.\n\n"
        . "Regards,\n"
        . "Classroom Bank";

    return [
        'subject' => $subject,
        'html' => $html,
        'text' => $text,
    ];
}
