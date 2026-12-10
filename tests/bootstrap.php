<?php
/**
 * Test bootstrap.
 *
 * The units under test are deliberately free of request side effects, so they
 * are loaded directly rather than through public/api/_bootstrap.php, which
 * sets headers, opens a database connection and exits on error at include
 * time.
 *
 * A fixed secret is defined here so token tests are deterministic. It is not
 * the placeholder, so it passes api_token_secret_problem() — the tests that
 * care about the placeholder pass it explicitly.
 */

define('API_TOKEN_SECRET', str_repeat('a1b2c3d4', 8));   // 64 chars
define('API_TOKEN_TTL', 3600);

require_once __DIR__ . '/../vendor/autoload.php';
