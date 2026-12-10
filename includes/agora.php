<?php
/**
 * Agora RTC credentials for a video call.
 *
 * The App ID identifies the project and is meant to reach the client. The
 * token is what authorises joining a channel, and it used to be printed into
 * the HTML of pm_chats.php, tl_chats.php and tm_chats.php — one static,
 * long-lived token, handed to anyone who loaded a chat page, usable to join
 * any channel on the project. Viewing the page source was enough.
 *
 * Credentials are now issued by an endpoint that checks the caller is signed
 * in and is a participant of the chat the call belongs to, and they are
 * scoped to that one channel and that one user id.
 *
 * TODO: mint the token here rather than reusing the configured one. Agora's
 * AccessToken2 is built from the App Certificate (Console > Project
 * Management > Enable certificate), which this project does not have. Set
 * AGORA_APP_CERTIFICATE and implement agora_mint_token() below; until then a
 * configured static token is reused, so it is still shared between callers —
 * the gain so far is that unauthenticated strangers no longer receive it.
 * See docs/ROADMAP.md.
 */

/** How long an issued set of credentials is advertised as valid, in seconds. */
const AGORA_TOKEN_TTL = 3600;

/**
 * Is a real per-user token possible with the current configuration?
 */
function agora_can_mint(): bool
{
    return defined('AGORA_APP_CERTIFICATE')
        && is_string(AGORA_APP_CERTIFICATE)
        && trim(AGORA_APP_CERTIFICATE) !== ''
        && AGORA_APP_CERTIFICATE !== 'your-agora-app-certificate';
}

/**
 * Credentials for one user joining one channel.
 *
 * @return array{appId:string,token:string,channel:string,uid:int,expiresAt:int,perUser:bool}
 * @throws RuntimeException when nothing usable is configured.
 */
function agora_credentials(string $channel, int $uid): array
{
    if (!defined('AGORA_APP_ID') || trim((string) AGORA_APP_ID) === ''
        || AGORA_APP_ID === 'your-agora-app-id') {
        throw new RuntimeException('Agora is not configured.');
    }

    $expires = time() + AGORA_TOKEN_TTL;

    if (agora_can_mint()) {
        return [
            'appId'     => (string) AGORA_APP_ID,
            'token'     => agora_mint_token($channel, $uid, $expires),
            'channel'   => $channel,
            'uid'       => $uid,
            'expiresAt' => $expires,
            'perUser'   => true,
        ];
    }

    // Fall back to the configured token. Still an improvement on printing it
    // into the page: the caller has been authenticated and checked against
    // the chat first.
    if (!defined('AGORA_TOKEN') || trim((string) AGORA_TOKEN) === ''
        || AGORA_TOKEN === 'your-agora-temp-token') {
        throw new RuntimeException('Agora is not configured.');
    }

    return [
        'appId'     => (string) AGORA_APP_ID,
        'token'     => (string) AGORA_TOKEN,
        'channel'   => $channel,
        'uid'       => $uid,
        'expiresAt' => $expires,
        'perUser'   => false,
    ];
}

/**
 * Build an Agora AccessToken2 for one channel and uid.
 *
 * Not implemented: it needs the App Certificate, which this project has never
 * had, and a token built from a guess cannot be tested against Agora. The
 * signature belongs here so the call sites are already correct when the
 * certificate is available.
 *
 * @throws RuntimeException always, for now.
 */
function agora_mint_token(string $channel, int $uid, int $expires): string
{
    throw new RuntimeException(
        'Per-user Agora tokens are not implemented yet: set AGORA_APP_CERTIFICATE '
        . 'and implement agora_mint_token() (AccessToken2). See docs/ROADMAP.md.'
    );
}
