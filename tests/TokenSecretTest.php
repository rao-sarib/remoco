<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The startup check on API_TOKEN_SECRET.
 *
 * Shipping with the template placeholder means the signing key is published in
 * this repository, so anyone could mint a valid token for any account. The API
 * refuses to serve in that state; these tests pin the conditions.
 */
final class TokenSecretTest extends TestCase
{
    public function testPlaceholderIsRejected(): void
    {
        $problem = api_token_secret_problem(API_TOKEN_SECRET_PLACEHOLDER);

        self::assertNotNull($problem);
        self::assertStringContainsString('placeholder', $problem);
    }

    public function testEmptySecretIsRejected(): void
    {
        self::assertNotNull(api_token_secret_problem(''));
        self::assertNotNull(api_token_secret_problem('   '));
        self::assertNotNull(api_token_secret_problem(null));
    }

    public function testShortSecretIsRejected(): void
    {
        $problem = api_token_secret_problem(str_repeat('a', API_TOKEN_SECRET_MIN_LENGTH - 1));

        self::assertNotNull($problem);
        self::assertStringContainsString('shorter', $problem);
    }

    public function testSecretOfExactlyTheMinimumLengthIsAccepted(): void
    {
        self::assertNull(api_token_secret_problem(str_repeat('a', API_TOKEN_SECRET_MIN_LENGTH)));
    }

    public function testGeneratedSecretIsAccepted(): void
    {
        // What the setup instructions tell an operator to run.
        self::assertNull(api_token_secret_problem(bin2hex(random_bytes(32))));
    }
}
