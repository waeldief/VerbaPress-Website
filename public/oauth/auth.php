<?php
/**
 * VerbaPress CMS — OAuth step 1: send the editor to GitHub.
 *
 * Sveltia CMS opens this URL in a popup when the editor clicks "Sign in with GitHub".
 * We create a random `state` (kept in a short-lived cookie), then bounce the popup to
 * GitHub's authorize screen. GitHub sends the editor back to callback.php.
 *
 * Secret configuration lives ABOVE the document root, so it can never be requested
 * over HTTP:  <home>/verba-oauth-config.php  (see deploy/oauth-config.example.php)
 */
declare(strict_types=1);

const OAUTH_STATE_COOKIE = 'verbapress_oauth_state';

$configPath = getenv('VERBA_OAUTH_CONFIG')
    ?: dirname(__DIR__, 2) . '/verba-oauth-config.php';

if (!is_file($configPath)) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><meta charset="utf-8"><title>VerbaPress CMS — OAuth not configured</title>'
        . '<body style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;margin:3rem auto">'
        . '<h1 style="font-size:1.15rem">OAuth proxy is not configured yet</h1>'
        . '<p>Upload <code>verba-oauth-config.php</code> to the account home directory '
        . '(one level above <code>verba.mwmworld.net</code>) with your GitHub OAuth app '
        . 'client id and secret, then reload this page.</p></body>';
    exit;
}

/** @var array{client_id:string,client_secret:string,callback_url:string,scope?:string} $config */
$config = require $configPath;

if (empty($config['client_id']) || empty($config['callback_url'])
    || str_contains((string) $config['client_id'], 'YOUR_')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo "OAuth proxy: verba-oauth-config.php still holds placeholder values.\n";
    exit;
}

$state = bin2hex(random_bytes(16));

setcookie(OAUTH_STATE_COOKIE, $state, [
    'expires'  => time() + 600,
    'path'     => '/oauth/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

$authorize = 'https://github.com/login/oauth/authorize?' . http_build_query([
    'client_id'    => $config['client_id'],
    'redirect_uri' => $config['callback_url'],
    'scope'        => $config['scope'] ?? 'public_repo',
    'state'        => $state,
    'allow_signup' => 'false',
], '', '&', PHP_QUERY_RFC3986);

header('Cache-Control: no-store');
header('Location: ' . $authorize, true, 302);
