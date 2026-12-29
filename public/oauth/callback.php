<?php
/**
 * VerbaPress CMS — OAuth step 2: swap the code for a token and hand it to Sveltia CMS.
 *
 * GitHub redirects here with ?code=...&state=... . We verify the state against the
 * cookie set by auth.php, exchange the code for an access token server-side (so the
 * client secret never reaches the browser), then post the token to the CMS window.
 */
declare(strict_types=1);

const OAUTH_STATE_COOKIE = 'verbapress_oauth_state';

$configPath = getenv('VERBA_OAUTH_CONFIG')
    ?: dirname(__DIR__, 2) . '/verba-oauth-config.php';

/** Render a human-readable failure page and stop. */
function fail(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><meta charset="utf-8"><title>VerbaPress CMS — sign-in failed</title>'
        . '<body style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;margin:3rem auto">'
        . '<h1 style="font-size:1.15rem">Sign-in failed</h1><p>'
        . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</p><p>You can close this window and try again.</p></body>';
    exit;
}

if (!is_file($configPath)) {
    fail(503, 'The OAuth proxy is not configured yet (verba-oauth-config.php is missing).');
}

/** @var array{client_id:string,client_secret:string,callback_url:string} $config */
$config = require $configPath;

$error = isset($_GET['error']) ? (string) $_GET['error'] : '';
if ($error !== '') {
    fail(400, 'GitHub returned: ' . $error);
}

$code  = isset($_GET['code']) ? (string) $_GET['code'] : '';
$state = isset($_GET['state']) ? (string) $_GET['state'] : '';
$sent  = isset($_COOKIE[OAUTH_STATE_COOKIE]) ? (string) $_COOKIE[OAUTH_STATE_COOKIE] : '';

if ($code === '') {
    fail(400, 'No authorization code was returned by GitHub.');
}
if ($sent === '' || !hash_equals($sent, $state)) {
    fail(400, 'The sign-in state did not match. Start again from the CMS sign-in button.');
}

// Clear the one-time state cookie.
setcookie(OAUTH_STATE_COOKIE, '', [
    'expires'  => time() - 3600,
    'path'     => '/oauth/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

// Exchange the code for an access token. The secret stays on the server.
$request = curl_init('https://github.com/login/oauth/access_token');
curl_setopt_array($request, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/json',
        'User-Agent: VerbaPress-CMS-OAuth',
    ],
    CURLOPT_POSTFIELDS     => http_build_query([
        'client_id'     => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'code'          => $code,
        'redirect_uri'  => $config['callback_url'],
    ]),
]);

$response = curl_exec($request);
$status   = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
$curlErr  = curl_error($request);
curl_close($request);

if ($response === false) {
    fail(502, 'Could not reach GitHub: ' . $curlErr);
}

/** @var array<string,mixed>|null $payload */
$payload = json_decode((string) $response, true);

if (!is_array($payload) || empty($payload['access_token'])) {
    $reason = is_array($payload) && isset($payload['error_description'])
        ? (string) $payload['error_description']
        : 'GitHub did not return an access token (HTTP ' . $status . ').';
    fail(502, $reason);
}

$token = (string) $payload['access_token'];
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Signed in — VerbaPress CMS</title>
  </head>
  <body style="font:16px/1.6 system-ui,sans-serif;text-align:center;padding:3rem 1rem;color:#0f172a">
    <p>Sign-in complete. This window will close itself.</p>
    <script>
      (function () {
        var token = <?php echo json_encode($token, JSON_UNESCAPED_SLASHES); ?>;
        var payload = JSON.stringify({ token: token, provider: 'github' });
        var target = 'authorization:github:success:' + payload;

        function receiveMessage(event) {
          if (window.opener) {
            window.opener.postMessage(target, event.origin);
          }
          window.removeEventListener('message', receiveMessage, false);
        }

        window.addEventListener('message', receiveMessage, false);

        if (window.opener) {
          window.opener.postMessage('authorizing:github', '*');
        }
        window.setTimeout(function () {
          if (window.opener) {
            window.close();
          }
        }, 4000);
      })();
    </script>
  </body>
</html>
