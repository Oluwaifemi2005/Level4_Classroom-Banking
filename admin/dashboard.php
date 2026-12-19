
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated administrators can access this page.
$admin = requireAuth('admin');

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Classroom Bank</title>
</head>
<body>

    <h1>Administrator Dashboard</h1>

    <p>
        Welcome,
        <?= htmlspecialchars($admin['first_name'], ENT_QUOTES, 'UTF-8'); ?>!
    </p>

    <p>You are logged in as an administrator.</p>

    <nav>
        <ul>
            <li>
                <a href="customers.php">Manage Customers</a>
            </li>
            <li>
                <a href="../logout.php">Logout</a>
            </li>
        </ul>
    </nav>

</body>
</html>
