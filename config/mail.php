<?php

/**
 * SMTP and application URL configuration for Classroom Bank.
 * Reads all values strictly from environment variables loaded by phpdotenv.
 * Never constructs URLs from untrusted HTTP_HOST headers.
 */

$rawAppUrl = trim((string) ($_ENV['APP_URL'] ?? ''));
$appUrl = rtrim($rawAppUrl, '/');

if ($appUrl !== '') {
    $parsedUrl = parse_url($appUrl);
    $urlScheme = strtolower((string) ($parsedUrl['scheme'] ?? ''));
    $urlHost = (string) ($parsedUrl['host'] ?? '');

    if (
        filter_var($appUrl, FILTER_VALIDATE_URL) === false ||
        !in_array($urlScheme, ['http', 'https'], true) ||
        $urlHost === ''
    ) {
        $appUrl = '';
    }
}

$rawEncryption = strtolower(trim((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'tls')));

if ($rawEncryption === 'tls' || $rawEncryption === 'starttls') {
    $encryption = 'tls';
} elseif ($rawEncryption === 'ssl' || $rawEncryption === 'smtps') {
    $encryption = 'ssl';
} else {
    $encryption = '';
}

$rawPort = trim((string) ($_ENV['MAIL_PORT'] ?? '587'));
$port = ctype_digit($rawPort) ? (int) $rawPort : 0;

$fromAddress = trim((string) ($_ENV['MAIL_FROM_ADDRESS'] ?? ''));
$fromName = trim((string) ($_ENV['MAIL_FROM_NAME'] ?? 'Classroom Bank'));

return [
    'app_url' => $appUrl,
    'host' => trim((string) ($_ENV['MAIL_HOST'] ?? '')),
    'port' => $port,
    'username' => trim((string) ($_ENV['MAIL_USERNAME'] ?? '')),
    'password' => (string) ($_ENV['MAIL_PASSWORD'] ?? ''),
    'encryption' => $encryption,
    'from_address' => $fromAddress,
    'from_name' => $fromName !== '' ? $fromName : 'Classroom Bank',
    'timeout' => 10,
];
