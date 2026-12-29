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

// A 4xx (not 5xx) on purpose: Cloudflare, which fronts this host, swaps an origin
// 5xx body for its own error page and the real reason would never reach the editor.
if ($response === false) {
    fail(400, 'Could not reach GitHub: ' . $curlErr);
}

/** @var array<string,mixed>|null $payload */
$payload = json_decode((string) $response, true);

if (!is_array($payload) || empty($payload['access_token'])) {
    if (is_array($payload) && isset($payload['error_description'])) {
        $reason = (string) $payload['error_description'];
    } elseif (is_array($payload) && isset($payload['error'])) {
        $reason = 'GitHub refused the token request: ' . (string) $payload['error']
            . '. Check that the client id and secret in verba-oauth-config.php match the OAuth App.';
    } else {
        $reason = 'GitHub did not return an access token (HTTP ' . $status . ').';
    }
    fail(400, $reason);
}

$token = (string) $payload['access_token'];

// --- Sanity check the token before handing it to the CMS ---------------------
// Sveltia calls GET /repos/{owner}/{repo} and reports "you don't have access to
// the repository" for a 401/403/404, which hides the real cause (bad scope,
// wrong repo, a token GitHub will not honour). Check it here so the editor gets
// the actual reason instead.
$scope = isset($payload['scope']) ? (string) $payload['scope'] : '';
$repo  = isset($config['repo']) ? (string) $config['repo'] : '';

/** GET a GitHub API URL with the token. @return array{0:int,1:string} */
function ghGet(string $url, string $token): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/vnd.github+json',
            'User-Agent: VerbaPress-CMS-OAuth',
            'Authorization: token ' . $token,
        ],
    ]);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [$status, (string) $body];
}

[$whoStatus, $whoBody] = ghGet('https://api.github.com/user', $token);
$who = json_decode($whoBody, true);
$login = is_array($who) && isset($who['login']) ? (string) $who['login'] : '';

if ($whoStatus !== 200) {
    fail(400, 'GitHub issued a token, but it is not valid (GET /user returned HTTP '
        . $whoStatus . '). The client id and secret may belong to a different OAuth App.');
}

if ($repo !== '') {
    [$repoStatus, $repoBody] = ghGet('https://api.github.com/repos/' . $repo, $token);
    if ($repoStatus !== 200) {
        $canPush = '';
        $decoded = json_decode($repoBody, true);
        if (is_array($decoded) && isset($decoded['permissions'])) {
            $canPush = isset($decoded['permissions']['push']) && $decoded['permissions']['push']
                ? 'yes' : 'no';
        }
        fail(400, 'Signed in as ' . ($login !== '' ? $login : 'unknown user')
            . ', but GitHub returned HTTP ' . $repoStatus . ' for the repository ' . $repo
            . ' (granted scopes: ' . ($scope !== '' ? $scope : 'none reported') . ')'
            . ($canPush !== '' ? ', push permission: ' . $canPush : '')
            . '. Check that the repository name in admin/config.yml matches, and that this'
            . ' account has write access to it.');
    }
    $decoded = json_decode($repoBody, true);
    $writeOk = is_array($decoded) && isset($decoded['permissions']['push'])
        && $decoded['permissions']['push'] === true;
    if (!$writeOk) {
        fail(400, 'Signed in as ' . ($login !== '' ? $login : 'unknown user')
            . ', but that account has read-only access to ' . $repo
            . ' (granted scopes: ' . ($scope !== '' ? $scope : 'none reported')
            . '). The CMS needs write access to save content.');
    }
}

header('X-VP-Signed-In-As: ' . $login);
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
