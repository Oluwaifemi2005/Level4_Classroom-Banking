<?php

use Predis\Client as PredisClient;

/**
 * Shared Redis helper layer for Classroom Bank.
 *
 * Isolation rules:
 * - Every key is strictly prefixed with `classroom_bank:`.
 * - Never calls FLUSHDB, FLUSHALL, KEYS *, or wildcard deletions.
 * - Fail-open: Redis errors are logged without credentials and never break MySQL operations.
 */

if (!defined('REDIS_KEY_PREFIX')) {
    define('REDIS_KEY_PREFIX', 'classroom_bank:');
}

if (!defined('REDIS_TRANSACTION_CACHE_TTL')) {
    define('REDIS_TRANSACTION_CACHE_TTL', 60);
}

/**
 * Build a namespace-isolated Redis key for Classroom Bank.
 */
function redisKey(string $suffix): string
{
    $cleanSuffix = ltrim($suffix, ':');

    if (str_starts_with($cleanSuffix, REDIS_KEY_PREFIX)) {
        return $cleanSuffix;
    }

    return REDIS_KEY_PREFIX . $cleanSuffix;
}

/**
 * Log a Redis error without exposing credentials, hostnames, or sensitive connection details.
 */
function redisLogError(string $context, Throwable $exception): void
{
    error_log(
        sprintf(
            'Classroom Bank Redis [%s] unavailable (%s). Falling back to fail-open behavior.',
            $context,
            get_class($exception)
        )
    );
}

/**
 * Internal state holder for the per-request Redis client singleton.
 *
 * @return array{client: ?PredisClient, unavailable: bool}
 */
function &redisClientState(): array
{
    static $state = [
        'client' => null,
        'unavailable' => false,
    ];

    return $state;
}

/**
 * Reset the cached per-request Redis client state (useful for testing or re-initialization).
 */
function resetRedisClientState(): void
{
    $state = &redisClientState();
    $state['client'] = null;
    $state['unavailable'] = false;
}

/**
 * Mark Redis as unavailable for the remainder of the current request
 * so subsequent operations fail open immediately without repeating timeouts.
 */
function markRedisUnavailable(): void
{
    $state = &redisClientState();
    $state['client'] = null;
    $state['unavailable'] = true;
}

/**
 * Return a connected Predis client, or null if Redis is unconfigured or unavailable.
 */
function getRedisClient(): ?PredisClient
{
    $state = &redisClientState();

    if ($state['unavailable']) {
        return null;
    }

    if ($state['client'] instanceof PredisClient) {
        return $state['client'];
    }

    if (!class_exists(PredisClient::class)) {
        $state['unavailable'] = true;
        error_log('Classroom Bank Redis [init] Predis client class not found. Falling back to fail-open behavior.');
        return null;
    }

    $config = require __DIR__ . '/../config/redis.php';

    if ($config['host'] === '' || $config['port'] <= 0) {
        $state['unavailable'] = true;
        error_log('Classroom Bank Redis [config] REDIS_HOST or REDIS_PORT is not configured. Falling back to fail-open behavior.');
        return null;
    }

    $parameters = [
        'scheme' => $config['scheme'],
        'host' => $config['host'],
        'port' => $config['port'],
        'timeout' => $config['timeout'],
        'read_write_timeout' => $config['read_write_timeout'],
    ];

    if ($config['username'] !== '') {
        $parameters['username'] = $config['username'];
    }

    if ($config['password'] !== '') {
        $parameters['password'] = $config['password'];
    }

    if ($config['scheme'] === 'tls') {
        $parameters['ssl'] = [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ];
    }

    try {
        $client = new PredisClient($parameters);
        $client->connect();

        $state['client'] = $client;
        return $client;
    } catch (Throwable $e) {
        redisLogError('connect', $e);
        markRedisUnavailable();
        return null;
    }
}

/**
 * Read and validate a JSON-encoded array from a namespaced Redis key.
 * Returns null on cache miss, Redis failure, or invalid/corrupted JSON so callers fall back to MySQL.
 */
function redisCacheGetJson(string $keySuffix): ?array
{
    $client = getRedisClient();

    if ($client === null) {
        return null;
    }

    try {
        $raw = $client->get(redisKey($keySuffix));

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            error_log('Classroom Bank Redis [cache_get] Cached payload is not an array; falling back to MySQL.');
            return null;
        }

        return $decoded;
    } catch (JsonException $e) {
        error_log('Classroom Bank Redis [cache_decode] Invalid JSON in cache; falling back to MySQL.');
        return null;
    } catch (Throwable $e) {
        redisLogError('cache_get', $e);
        markRedisUnavailable();
        return null;
    }
}

/**
 * Store a JSON-encoded array in a namespaced Redis key with an explicit TTL.
 * Failures are logged and ignored so MySQL-backed responses are never interrupted.
 */
function redisCacheSetJson(
    string $keySuffix,
    array $data,
    int $ttlSeconds = REDIS_TRANSACTION_CACHE_TTL
): bool {
    if ($ttlSeconds <= 0) {
        return false;
    }

    $client = getRedisClient();

    if ($client === null) {
        return false;
    }

    try {
        $encoded = json_encode($data, JSON_THROW_ON_ERROR);
        $client->setex(redisKey($keySuffix), $ttlSeconds, $encoded);
        return true;
    } catch (JsonException $e) {
        error_log('Classroom Bank Redis [cache_encode] Failed to JSON-encode cache payload.');
        return false;
    } catch (Throwable $e) {
        redisLogError('cache_set', $e);
        markRedisUnavailable();
        return false;
    }
}

/**
 * Targeted deletion of exact namespaced keys only.
 */
function redisDeleteKeys(array $keySuffixes): bool
{
    if (empty($keySuffixes)) {
        return true;
    }

    $client = getRedisClient();

    if ($client === null) {
        return false;
    }

    $keys = [];
    foreach ($keySuffixes as $suffix) {
        if (is_string($suffix) && $suffix !== '') {
            $keys[] = redisKey($suffix);
        }
    }

    if (empty($keys)) {
        return true;
    }

    try {
        $client->del($keys);
        return true;
    } catch (Throwable $e) {
        redisLogError('delete', $e);
        markRedisUnavailable();
        return false;
    }
}

/**
 * Build cache key suffixes for a specific customer's transaction caches.
 */
function dashboardRecentTransactionsCacheKey(int $accountId): string
{
    return 'dashboard:recent_tx:account:' . $accountId;
}

function transactionHistoryCacheKey(int $accountId, string $filter): string
{
    $safeFilter = $filter === '7days' ? '7days' : 'all';
    return 'transactions:account:' . $accountId . ':' . $safeFilter;
}

/**
 * Invalidate all transaction list caches for a specific account ID.
 * Always called strictly AFTER successful MySQL writes/commits; never throws.
 */
function invalidateAccountTransactionCaches(int $accountId): void
{
    if ($accountId <= 0) {
        return;
    }

    redisDeleteKeys([
        dashboardRecentTransactionsCacheKey($accountId),
        transactionHistoryCacheKey($accountId, 'all'),
        transactionHistoryCacheKey($accountId, '7days'),
    ]);
}
