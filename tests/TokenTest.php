<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The bearer token layer.
 *
 * A token is the only thing standing between a request and someone's account,
 * and it is verified by code this project wrote rather than a library, so the
 * failure cases matter more than the happy path.
 */
final class TokenTest extends TestCase
{
    private const SECRET = 'f3a9c1d7e5b20486f3a9c1d7e5b20486';   // 32 chars

    public function testRoundTripReturnsTheClaims(): void
    {
        $token = issue_token(
            ['sub' => 42, 'type' => 'employee', 'designation' => 'Team Lead'],
            self::SECRET
        );
        $claims = verify_token($token, self::SECRET);

        self::assertIsArray($claims);
        self::assertSame(42, $claims['sub']);
        self::assertSame('employee', $claims['type']);
        self::assertSame('Team Lead', $claims['designation']);
    }

    public function testIssuedTokenCarriesIssuedAtAndExpiry(): void
    {
        $claims = verify_token(issue_token(['sub' => 1], self::SECRET, 600), self::SECRET);

        self::assertArrayHasKey('iat', $claims);
        self::assertArrayHasKey('exp', $claims);
        self::assertSame(600, $claims['exp'] - $claims['iat']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        // Negative TTL puts the expiry in the past.
        $token = issue_token(['sub' => 1], self::SECRET, -30);

        self::assertNull(verify_token($token, self::SECRET));
    }

    public function testTokenSignedWithAnotherSecretIsRejected(): void
    {
        $token = issue_token(['sub' => 1], 'a-completely-different-secret-value');

        self::assertNull(verify_token($token, self::SECRET));
    }

    public function testTamperedPayloadIsRejected(): void
    {
        // Escalate 'sub' from 1 to 999 and keep the original signature.
        $token = issue_token(['sub' => 1, 'type' => 'employee'], self::SECRET);
        [$body, $signature] = explode('.', $token);

        $claims = json_decode(b64url_decode($body), true);
        $claims['sub'] = 999;
        $forged = b64url_encode(json_encode($claims)) . '.' . $signature;

        self::assertNull(verify_token($forged, self::SECRET));
    }

    public function testTamperedSignatureIsRejected(): void
    {
        $token = issue_token(['sub' => 1], self::SECRET);
        [$body] = explode('.', $token);

        self::assertNull(verify_token($body . '.not-the-signature', self::SECRET));
    }

    /** @dataProvider malformedTokens */
    public function testMalformedTokenIsRejected(string $token): void
    {
        self::assertNull(verify_token($token, self::SECRET));
    }

    public static function malformedTokens(): array
    {
        return [
            'empty'          => [''],
            'no separator'   => ['abcdef'],
            'too many parts' => ['a.b.c'],
            'not base64'     => ['!!!.???'],
            'empty body'     => ['.' . 'sig'],
        ];
    }

    public function testNoneOfTheRejectionsThrow(): void
    {
        // verify_token is called on attacker-controlled input, so it has to
        // answer null rather than raise — an uncaught error here would be a
        // 500 on every malformed Authorization header.
        self::assertNull(verify_token('garbage', self::SECRET));
        self::assertNull(verify_token(b64url_encode('not json') . '.x', self::SECRET));
    }
}
