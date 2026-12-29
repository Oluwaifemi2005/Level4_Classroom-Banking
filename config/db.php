<?php

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Read database credentials from environment variables.
$host = $_ENV['DB_HOST'];
$username = $_ENV['DB_USERNAME'];
$password = $_ENV['DB_PASSWORD'];
$database = $_ENV['DB_DATABASE'];

try {
    $conn = new mysqli(
        $host,
        $username,
        $password,
        $database
    );

    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+00:00'");

} catch (mysqli_sql_exception $e) {
    // Record the technical error privately in the server log.
    error_log($e->getMessage());

    // Show users a safe, generic message.
    die('Database connection failed. Please check your configuration.');
}