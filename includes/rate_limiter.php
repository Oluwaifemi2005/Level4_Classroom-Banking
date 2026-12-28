<?php

/**
 * Redis-backed atomic login rate limiting for Classroom Bank.
 *
 * Policy:
 * - Account + IP pair: max 5 failed attempts per 15-minute (900 s) window.
 * - IP-only safeguard: max 50 failed attempts per 15-minute (900 s) window.
 * - Identifiers are SHA-256 hashed; raw passwords and raw emails are never stored in Redis.
 * - Fail-open: if Redis is unavailable, errors are logged without credentials and
 *   authentication continues using existing MySQL + password_verify + CSRF protections.
 */

if (!defined('LOGIN_RATE_LIMIT_WINDOW_SECONDS')) {
    define('LOGIN_RATE_LIMIT_WINDOW_SECONDS', 900);
}

if (!defined('LOGIN_PAIR_MAX_ATTEMPTS')) {
    define('LOGIN_PAIR_MAX_ATTEMPTS', 5);
}

if (!defined('LOGIN_IP_MAX_ATTEMPTS')) {
    define('LOGIN_IP_MAX_ATTEMPTS', 50);
}

/**
 * Retrieve the client IP address from the server environment.
 */
function getClientIpAddress(): string
{
    $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!is_string($remoteAddr) || trim($remoteAddr) === '') {
        return '0.0.0.0';
    }

    return trim($remoteAddr);
}

/**
 * Build hashed, namespace-isolated Redis keys for login attempts.
 */
function loginPairRateLimitKey(string $ip, string $normalizedEmail): string
{
    $hash = hash('sha256', trim($ip) . '|' . strtolower(trim($normalizedEmail)));
    return redisKey('login_attempts:pair:' . $hash);
}

function loginIpRateLimitKey(string $ip): string
{
    $hash = hash('sha256', trim($ip));
    return redisKey('login_attempts:ip:' . $hash);
}

/**
 * Build a user-friendly cooldown message that does not reveal account existence.
 */
function formatLoginCooldownMessage(int $retryAfterSeconds): string
{
    $minutes = max(1, (int) ceil($retryAfterSeconds / 60));
    $unit = $minutes === 1 ? 'minute' : 'minutes';

    return sprintf(
        'Too many failed login attempts. Please wait %d %s before trying again.',
        $minutes,
        $unit
    );
}

/**
 * Check whether a login attempt is currently allowed.
 *
 * @return array{allowed: bool, retry_after: int, message: string}
 */
function checkLoginRateLimit(string $ip, string $normalizedEmail): array
{
    $client = getRedisClient();

    if ($client === null) {
        return [
            'allowed' => true,
            'retry_after' => 0,
            'message' => '',
        ];
    }

    $pairKey = loginPairRateLimitKey($ip, $normalizedEmail);
    $ipKey = loginIpRateLimitKey($ip);

    $luaScript = <<<'LUA'
local pairCount = tonumber(redis.call('GET', KEYS[1]) or '0')
local pairTtl = tonumber(redis.call('TTL', KEYS[1]))
local ipCount = tonumber(redis.call('GET', KEYS[2]) or '0')
local ipTtl = tonumber(redis.call('TTL', KEYS[2]))
return {pairCount, pairTtl, ipCount, ipTtl}
LUA;

    try {
        $result = $client->eval($luaScript, 2, $pairKey, $ipKey);

        if (!is_array($result) || count($result) < 4) {
            return [
                'allowed' => true,
                'retry_after' => 0,
                'message' => '',
            ];
        }

        $pairCount = (int) $result[0];
        $pairTtl = (int) $result[1];
        $ipCount = (int) $result[2];
        $ipTtl = (int) $result[3];

        $retryAfter = 0;

        if ($pairCount >= LOGIN_PAIR_MAX_ATTEMPTS) {
            $retryAfter = max($retryAfter, $pairTtl > 0 ? $pairTtl : LOGIN_RATE_LIMIT_WINDOW_SECONDS);
        }

        if ($ipCount >= LOGIN_IP_MAX_ATTEMPTS) {
            $retryAfter = max($retryAfter, $ipTtl > 0 ? $ipTtl : LOGIN_RATE_LIMIT_WINDOW_SECONDS);
        }

        if ($retryAfter > 0) {
            return [
                'allowed' => false,
                'retry_after' => $retryAfter,
                'message' => formatLoginCooldownMessage($retryAfter),
            ];
        }

        return [
            'allowed' => true,
            'retry_after' => 0,
            'message' => '',
        ];
    } catch (Throwable $e) {
        redisLogError('rate_limit_check', $e);
        markRedisUnavailable();

        return [
            'allowed' => true,
            'retry_after' => 0,
            'message' => '',
        ];
    }
}

/**
 * Atomically record a failed login attempt for both Account+IP and IP-only counters.
 *
 * @return array{blocked: bool, retry_after: int, message: string, pair_count: int, ip_count: int}
 */
function recordFailedLoginAttempt(string $ip, string $normalizedEmail): array
{
    $client = getRedisClient();

    if ($client === null) {
        return [
            'blocked' => false,
            'retry_after' => 0,
            'message' => '',
            'pair_count' => 0,
            'ip_count' => 0,
        ];
    }

    $pairKey = loginPairRateLimitKey($ip, $normalizedEmail);
    $ipKey = loginIpRateLimitKey($ip);
    $window = LOGIN_RATE_LIMIT_WINDOW_SECONDS;

    $luaScript = <<<'LUA'
local window = tonumber(ARGV[1])

local pairCount = redis.call('INCR', KEYS[1])
if pairCount == 1 then
    redis.call('EXPIRE', KEYS[1], window)
end
local pairTtl = redis.call('TTL', KEYS[1])
if pairTtl < 0 then
    redis.call('EXPIRE', KEYS[1], window)
    pairTtl = window
end

local ipCount = redis.call('INCR', KEYS[2])
if ipCount == 1 then
    redis.call('EXPIRE', KEYS[2], window)
end
local ipTtl = redis.call('TTL', KEYS[2])
if ipTtl < 0 then
    redis.call('EXPIRE', KEYS[2], window)
    ipTtl = window
end

return {pairCount, pairTtl, ipCount, ipTtl}
LUA;

    try {
        $result = $client->eval($luaScript, 2, $pairKey, $ipKey, $window);

        if (!is_array($result) || count($result) < 4) {
            return [
                'blocked' => false,
                'retry_after' => 0,
                'message' => '',
                'pair_count' => 0,
                'ip_count' => 0,
            ];
        }

        $pairCount = (int) $result[0];
        $pairTtl = (int) $result[1];
        $ipCount = (int) $result[2];
        $ipTtl = (int) $result[3];

        $retryAfter = 0;

        if ($pairCount >= LOGIN_PAIR_MAX_ATTEMPTS) {
            $retryAfter = max($retryAfter, $pairTtl > 0 ? $pairTtl : $window);
        }

        if ($ipCount >= LOGIN_IP_MAX_ATTEMPTS) {
            $retryAfter = max($retryAfter, $ipTtl > 0 ? $ipTtl : $window);
        }

        return [
            'blocked' => $retryAfter > 0,
            'retry_after' => $retryAfter,
            'message' => $retryAfter > 0 ? formatLoginCooldownMessage($retryAfter) : '',
            'pair_count' => $pairCount,
            'ip_count' => $ipCount,
        ];
    } catch (Throwable $e) {
        redisLogError('rate_limit_record', $e);
        markRedisUnavailable();

        return [
            'blocked' => false,
            'retry_after' => 0,
            'message' => '',
            'pair_count' => 0,
            'ip_count' => 0,
        ];
    }
}

/**
 * Clear the Account + IP failed login counter after successful authentication.
 * Leaves the broader IP-only counter intact.
 */
function clearLoginRateLimit(string $ip, string $normalizedEmail): void
{
    $pairKey = loginPairRateLimitKey($ip, $normalizedEmail);
    redisDeleteKeys([$pairKey]);
}

/* ==========================================================================
   Password Reset Request Rate Limiting (Fail-Closed)
   Policy:
   - Normalized email + IP pair: max 3 requests per 15-minute (900 s) window.
   - IP-only safeguard: max 15 requests per 15-minute (900 s) window.
   - Atomic Lua check-and-increment; never modifies login rate-limit counters.
   - Fails closed if Redis is unavailable so reset emails cannot be abused.
   ========================================================================== */

if (!defined('PASSWORD_RESET_RATE_LIMIT_WINDOW_SECONDS')) {
    define('PASSWORD_RESET_RATE_LIMIT_WINDOW_SECONDS', 900);
}

if (!defined('PASSWORD_RESET_PAIR_MAX_REQUESTS')) {
    define('PASSWORD_RESET_PAIR_MAX_REQUESTS', 3);
}

if (!defined('PASSWORD_RESET_IP_MAX_REQUESTS')) {
    define('PASSWORD_RESET_IP_MAX_REQUESTS', 15);
}

/**
 * Build hashed, namespace-isolated Redis keys for password-reset requests.
 */
function passwordResetPairRateLimitKey(string $ip, string $normalizedEmail): string
{
    $hash = hash('sha256', trim($ip) . '|' . strtolower(trim($normalizedEmail)));
    return redisKey('pwd_reset_attempts:pair:' . $hash);
}

function passwordResetIpRateLimitKey(string $ip): string
{
    $hash = hash('sha256', trim($ip));
    return redisKey('pwd_reset_attempts:ip:' . $hash);
}

/**
 * Atomically check and consume one password-reset request slot.
 * Fails closed when Redis is unavailable.
 *
 * @return array{
 *     allowed: bool,
 *     reason: string,
 *     retry_after: int,
 *     pair_count: int,
 *     ip_count: int
 * }
 */
function consumePasswordResetRateLimit(string $ip, string $normalizedEmail): array
{
    $client = getRedisClient();

    if ($client === null) {
        error_log('Classroom Bank Redis [pwd_reset_rate_limit] Redis unavailable; failing closed for password reset.');
        return [
            'allowed' => false,
            'reason' => 'unavailable',
            'retry_after' => 0,
            'pair_count' => 0,
            'ip_count' => 0,
        ];
    }

    $pairKey = passwordResetPairRateLimitKey($ip, $normalizedEmail);
    $ipKey = passwordResetIpRateLimitKey($ip);
    $window = PASSWORD_RESET_RATE_LIMIT_WINDOW_SECONDS;
    $pairMax = PASSWORD_RESET_PAIR_MAX_REQUESTS;
    $ipMax = PASSWORD_RESET_IP_MAX_REQUESTS;

    $luaScript = <<<'LUA'
local window = tonumber(ARGV[1])
local pairMax = tonumber(ARGV[2])
local ipMax = tonumber(ARGV[3])

local pairCount = tonumber(redis.call('GET', KEYS[1]) or '0')
local ipCount = tonumber(redis.call('GET', KEYS[2]) or '0')

if pairCount >= pairMax or ipCount >= ipMax then
    local pairTtl = tonumber(redis.call('TTL', KEYS[1]))
    local ipTtl = tonumber(redis.call('TTL', KEYS[2]))
    return {0, pairCount, pairTtl, ipCount, ipTtl}
end

pairCount = redis.call('INCR', KEYS[1])
if pairCount == 1 then
    redis.call('EXPIRE', KEYS[1], window)
end
local pairTtl = tonumber(redis.call('TTL', KEYS[1]))
if pairTtl < 0 then
    redis.call('EXPIRE', KEYS[1], window)
    pairTtl = window
end

ipCount = redis.call('INCR', KEYS[2])
if ipCount == 1 then
    redis.call('EXPIRE', KEYS[2], window)
end
local ipTtl = tonumber(redis.call('TTL', KEYS[2]))
if ipTtl < 0 then
    redis.call('EXPIRE', KEYS[2], window)
    ipTtl = window
end

return {1, pairCount, pairTtl, ipCount, ipTtl}
LUA;

    try {
        $result = $client->eval($luaScript, 2, $pairKey, $ipKey, $window, $pairMax, $ipMax);

        if (!is_array($result) || count($result) < 5) {
            error_log('Classroom Bank Redis [pwd_reset_rate_limit] Unexpected Lua result; failing closed.');
            return [
                'allowed' => false,
                'reason' => 'unavailable',
                'retry_after' => 0,
                'pair_count' => 0,
                'ip_count' => 0,
            ];
        }

        $allowed = ((int) $result[0]) === 1;
        $pairCount = (int) $result[1];
        $pairTtl = (int) $result[2];
        $ipCount = (int) $result[3];
        $ipTtl = (int) $result[4];

        if (!$allowed) {
            $retryAfter = 0;

            if ($pairCount >= $pairMax) {
                $retryAfter = max($retryAfter, $pairTtl > 0 ? $pairTtl : $window);
            }

            if ($ipCount >= $ipMax) {
                $retryAfter = max($retryAfter, $ipTtl > 0 ? $ipTtl : $window);
            }

            return [
                'allowed' => false,
                'reason' => 'rate_limited',
                'retry_after' => $retryAfter,
                'pair_count' => $pairCount,
                'ip_count' => $ipCount,
            ];
        }

        return [
            'allowed' => true,
            'reason' => 'ok',
            'retry_after' => 0,
            'pair_count' => $pairCount,
            'ip_count' => $ipCount,
        ];
    } catch (Throwable $e) {
        redisLogError('pwd_reset_rate_limit', $e);
        markRedisUnavailable();

        return [
            'allowed' => false,
            'reason' => 'unavailable',
            'retry_after' => 0,
            'pair_count' => 0,
            'ip_count' => 0,
        ];
    }
}




/* ==========================================================================
   Transaction PIN Rate Limiting
   Policy:
   - Customer: max 5 failed PIN attempts per 15-minute window.
   - IP address: max 50 failed PIN attempts per 15-minute window.
   - Fail-closed if Redis is unavailable.
   ========================================================================== */

if (!defined('PIN_RATE_LIMIT_WINDOW_SECONDS')) {
    define('PIN_RATE_LIMIT_WINDOW_SECONDS', 900);
}

if (!defined('PIN_CUSTOMER_MAX_ATTEMPTS')) {
    define('PIN_CUSTOMER_MAX_ATTEMPTS', 5);
}

if (!defined('PIN_IP_MAX_ATTEMPTS')) {
    define('PIN_IP_MAX_ATTEMPTS', 50);
}



/**
 * Build a hashed Redis key for a customer's failed PIN attempts.
 */
function pinCustomerRateLimitKey(int $userId): string
{
    return redisKey('pin_attempts:customer:' . $userId);
}

/**
 * Build a hashed Redis key for failed PIN attempts from an IP address.
 */
function pinIpRateLimitKey(string $ip): string
{
    $hash = hash('sha256', trim($ip));

    return redisKey('pin_attempts:ip:' . $hash);
}


/**
 * Build a user-friendly transaction PIN cooldown message.
 */
function formatPinCooldownMessage(int $retryAfterSeconds): string
{
    $minutes = max(1, (int) ceil($retryAfterSeconds / 60));

    $unit = $minutes === 1 ? 'minute' : 'minutes';

    return sprintf(
        'Too many incorrect transaction PIN attempts. Please try again in %d %s.',
        $minutes,
        $unit
    );
}


/**
 * Check whether a transaction PIN attempt is currently allowed.
 *
 * @return array{allowed: bool, retry_after: int, message: string}
 */
function checkPinRateLimit(int $userId, string $ip): array
{
    $client = getRedisClient();

    // Fail closed if Redis is unavailable.
    if ($client === null) {
        return [
            'allowed' => false,
            'retry_after' => 0,
            'message' => 'Transaction verification is temporarily unavailable. Please try again later.',
        ];
    }

    $customerKey = pinCustomerRateLimitKey($userId);
    $ipKey = pinIpRateLimitKey($ip);

    $luaScript = <<<'LUA'
local customerCount = tonumber(redis.call('GET', KEYS[1]) or '0')
local customerTtl = tonumber(redis.call('TTL', KEYS[1]))

local ipCount = tonumber(redis.call('GET', KEYS[2]) or '0')
local ipTtl = tonumber(redis.call('TTL', KEYS[2]))

return {customerCount, customerTtl, ipCount, ipTtl}
LUA;

    try {
        $result = $client->eval(
            $luaScript,
            2,
            $customerKey,
            $ipKey
        );

        if (!is_array($result) || count($result) < 4) {
            throw new RuntimeException('Unexpected PIN rate-limit response.');
        }

        $customerCount = (int) $result[0];
        $customerTtl = (int) $result[1];

        $ipCount = (int) $result[2];
        $ipTtl = (int) $result[3];

        $retryAfter = 0;

        if ($customerCount >= PIN_CUSTOMER_MAX_ATTEMPTS) {
            $retryAfter = max(
                $retryAfter,
                $customerTtl > 0
                    ? $customerTtl
                    : PIN_RATE_LIMIT_WINDOW_SECONDS
            );
        }

        if ($ipCount >= PIN_IP_MAX_ATTEMPTS) {
            $retryAfter = max(
                $retryAfter,
                $ipTtl > 0
                    ? $ipTtl
                    : PIN_RATE_LIMIT_WINDOW_SECONDS
            );
        }

        if ($retryAfter > 0) {
            return [
                'allowed' => false,
                'retry_after' => $retryAfter,
                'message' => formatPinCooldownMessage($retryAfter),
            ];
        }

        return [
            'allowed' => true,
            'retry_after' => 0,
            'message' => '',
        ];

    } catch (Throwable $e) {
        redisLogError('pin_rate_limit_check', $e);
        markRedisUnavailable();

        return [
            'allowed' => false,
            'retry_after' => 0,
            'message' => 'Transaction verification is temporarily unavailable. Please try again later.',
        ];
    }
}



/**
 * Atomically record a failed transaction PIN attempt.
 *
 * @return array{
 *     blocked: bool,
 *     retry_after: int,
 *     message: string,
 *     customer_count: int,
 *     ip_count: int
 * }
 */
function recordFailedPinAttempt(int $userId, string $ip): array
{
    $client = getRedisClient();

    if ($client === null) {
        return [
            'blocked' => true,
            'retry_after' => 0,
            'message' => 'Transaction verification is temporarily unavailable. Please try again later.',
            'customer_count' => 0,
            'ip_count' => 0,
        ];
    }

    $customerKey = pinCustomerRateLimitKey($userId);
    $ipKey = pinIpRateLimitKey($ip);

    $window = PIN_RATE_LIMIT_WINDOW_SECONDS;

    $luaScript = <<<'LUA'
local window = tonumber(ARGV[1])

local customerCount = redis.call('INCR', KEYS[1])

if customerCount == 1 then
    redis.call('EXPIRE', KEYS[1], window)
end

local customerTtl = redis.call('TTL', KEYS[1])

if customerTtl < 0 then
    redis.call('EXPIRE', KEYS[1], window)
end

local ipCount = redis.call('INCR', KEYS[2])

if ipCount == 1 then
    redis.call('EXPIRE', KEYS[2], window)
end

local ipTtl = redis.call('TTL', KEYS[2])

if ipTtl < 0 then
    redis.call('EXPIRE', KEYS[2], window)
end

customerTtl = redis.call('TTL', KEYS[1])
ipTtl = redis.call('TTL', KEYS[2])

return {customerCount, customerTtl, ipCount, ipTtl}
LUA;

    try {
        $result = $client->eval(
            $luaScript,
            2,
            $customerKey,
            $ipKey,
            $window
        );

        if (!is_array($result) || count($result) < 4) {
            throw new RuntimeException('Unexpected PIN rate-limit response.');
        }

        $customerCount = (int) $result[0];
        $customerTtl = (int) $result[1];

        $ipCount = (int) $result[2];
        $ipTtl = (int) $result[3];

        $retryAfter = 0;

        if ($customerCount >= PIN_CUSTOMER_MAX_ATTEMPTS) {
            $retryAfter = max(
                $retryAfter,
                $customerTtl > 0 ? $customerTtl : $window
            );
        }

        if ($ipCount >= PIN_IP_MAX_ATTEMPTS) {
            $retryAfter = max(
                $retryAfter,
                $ipTtl > 0 ? $ipTtl : $window
            );
        }

        return [
            'blocked' => $retryAfter > 0,
            'retry_after' => $retryAfter,
            'message' => $retryAfter > 0
                ? formatPinCooldownMessage($retryAfter)
                : '',
            'customer_count' => $customerCount,
            'ip_count' => $ipCount,
        ];

    } catch (Throwable $e) {
        redisLogError('pin_rate_limit_record', $e);
        markRedisUnavailable();

        return [
            'blocked' => true,
            'retry_after' => 0,
            'message' => 'Transaction verification is temporarily unavailable. Please try again later.',
            'customer_count' => 0,
            'ip_count' => 0,
        ];
    }
}


/**
 * Clear a customer's failed PIN counter after successful verification.
 * Leaves the broader IP-only counter intact.
 */
function clearPinRateLimit(int $userId): void
{
    $customerKey = pinCustomerRateLimitKey($userId);

    redisDeleteKeys([$customerKey]);
}