<?php

require_once __DIR__ . '/init.php';

/**
 * Require an authenticated user.
 * Optionally restrict access to a specific role.
 */
function requireAuth(?string $requiredRole = null): array
{
    global $conn;

    // Check whether the user is logged in.
    if (
        empty($_SESSION['user_id']) ||
        !isset($_SESSION['last_activity'])
    ) {
        header('Location: ../login.php');
        exit;
    }

    // Expire the session after 15 minutes of inactivity.
    if (time() - $_SESSION['last_activity'] >= 900) {

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        header('Location: ../login.php');
        exit;
    }

    // Retrieve the authenticated user from the database.
    $userId = (int) $_SESSION['user_id'];

    $stmt = $conn->prepare(
        "SELECT id, first_name, last_name, email, role, photo, session_version
         FROM users
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    $stmt->close();

    // Reject deleted or invalid accounts.
    if (!$user) {
        $_SESSION = [];
        session_destroy();

        header('Location: ../login.php');
        exit;
    }

    // Invalidate sessions whose version is missing or no longer matches the database.
    if (
        !isset($_SESSION['session_version']) ||
        (int) $_SESSION['session_version'] !== (int) $user['session_version']
    ) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();

        header('Location: ../login.php');
        exit;
    }

    // Enforce role-based authorization.
    if (
        $requiredRole !== null &&
        $user['role'] !== $requiredRole
    ) {
        http_response_code(403);
        exit('Access denied. You are not authorized to view this page.');
    }

    // Update the last activity time.
    $_SESSION['last_activity'] = time();

    return $user;
}
