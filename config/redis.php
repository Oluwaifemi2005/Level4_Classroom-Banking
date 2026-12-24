<?php

/**
 * Redis Cloud connection configuration.
 * Reads credentials strictly from environment variables and stays separate from MySQL config.
 */

$rawScheme = strtolower(trim((string) ($_ENV['REDIS_SCHEME'] ?? '')));

if ($rawScheme === 'rediss' || $rawScheme === 'tls') {
    $scheme = 'tls';
} elseif ($rawScheme === 'tcp' || $rawScheme === 'redis') {
    $scheme = 'tcp';
} else {
    // Default to TLS when unspecified; set REDIS_SCHEME=tcp for non-TLS endpoints.
    $scheme = 'tls';
}

return [
    'scheme' => $scheme,
    'host' => trim((string) ($_ENV['REDIS_HOST'] ?? '')),
    'port' => (int) ($_ENV['REDIS_PORT'] ?? 6379),
    'username' => trim((string) ($_ENV['REDIS_USERNAME'] ?? '')),
    'password' => (string) ($_ENV['REDIS_PASSWORD'] ?? ''),
    'timeout' => 2.0,
    'read_write_timeout' => 2.0,
];
