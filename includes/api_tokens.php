<?php
/**
 * Bearer token layer for the mobile API.
 *
 * Lifted out of public/api/_bootstrap.php so it can be exercised directly.
 * The bootstrap opens a database connection, sets headers and exits on error
 * at include time, so none of this could be reached from a test while it
 * lived there — which is how the placeholder-secret hole went unnoticed.
 *
 * Nothing here touches $_SERVER, the database, or output.
 */

const API_TOKEN_SECRET_MIN_LENGTH = 32;
const API_TOKEN_SECRET_PLACEHOLDER = 'replace-me-with-a-64-char-random-hex-string';

/** base64url without padding. */
function b64url_encode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64url_decode(string $txt): string
{
    return base64_decode(strtr($txt, '-_', '+/'));
}

/**
 * Why the configured secret is unusable, or null when it is fine.
 *
 * API_TOKEN_SECRET signs every bearer token. Left at the template placeholder
 * it is public knowledge, so anyone could mint a valid token for any account.
 * Too short and it is brute-forceable.
 */
function api_token_secret_problem(?string $secret): ?string
{
    if ($secret === null || trim($secret) === '') {
        return 'API_TOKEN_SECRET is not set.';
    }
    if ($secret === API_TOKEN_SECRET_PLACEHOLDER) {
        return 'API_TOKEN_SECRET is still the template placeholder.';
    }
    if (strlen($secret) < API_TOKEN_SECRET_MIN_LENGTH) {
        return 'API_TOKEN_SECRET is shorter than ' . API_TOKEN_SECRET_MIN_LENGTH . ' characters.';
    }
    return null;
}

/**
 * Mint a signed token for a set of claims. Adds iat/exp automatically.
 *
 * @param array $claims e.g. ['sub' => 42, 'type' => 'employee',
 *                            'company_id' => 'ABC123', 'designation' => 'Team Lead']
 */
function issue_token(array $claims, ?string $secret = null, ?int $ttl = null): string
{
    $secret = $secret ?? (defined('API_TOKEN_SECRET') ? API_TOKEN_SECRET : '');
    $ttl    = $ttl    ?? (defined('API_TOKEN_TTL') ? API_TOKEN_TTL : 604800);

    $now = time();
    $payload = $claims + ['iat' => $now, 'exp' => $now + $ttl];
    $body = b64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES));
    $sig  = b64url_encode(hash_hmac('sha256', $body, $secret, true));
    return $body . '.' . $sig;
}

/**
 * Verify a token's signature and expiry. Returns the claims, or null.
 *
 * hash_equals, not ===, so the comparison does not leak the signature one
 * byte at a time through its timing.
 */
function verify_token(string $token, ?string $secret = null): ?array
{
    $secret = $secret ?? (defined('API_TOKEN_SECRET') ? API_TOKEN_SECRET : '');

    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        return null;
    }
    [$body, $sig] = $parts;
    $expected = b64url_encode(hash_hmac('sha256', $body, $secret, true));
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $claims = json_decode(b64url_decode($body), true);
    if (!is_array($claims) || !isset($claims['exp']) || time() >= (int) $claims['exp']) {
        return null;
    }
    return $claims;
}
