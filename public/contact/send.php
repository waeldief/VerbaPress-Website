<?php
/**
 * VerbaPress — contact form endpoint.
 *
 * POST only. Guards, in order: method, method-check, honeypot, minimum fill
 * time, per-IP rate limit, field validation, then SMTP delivery.
 *
 * SMTP credentials live ABOVE the document root so they can never be requested
 * over HTTP:  <home>/verbapress-mail-config.php   (see deploy/mail-config.example.php)
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** Send a JSON reply and stop. */
function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

$configPath = getenv('VERBAPRESS_MAIL_CONFIG')
    ?: dirname(__DIR__, 2) . '/verbapress-mail-config.php';

if (!is_file($configPath)) {
    respond(503, ['ok' => false, 'error' => 'The contact form is not switched on yet.']);
}

/** @var array<string,mixed> $config */
$config = require $configPath;

if (empty($config['host']) || empty($config['to_email']) || empty($config['from_email'])) {
    respond(503, ['ok' => false, 'error' => 'The contact form is not configured correctly.']);
}

// --- Honeypot ---------------------------------------------------------------
// A real person never fills this in; a bot walking the form does. Answer as if
// the message went through so the bot gets no signal to adapt.
if (trim((string) ($_POST['website'] ?? '')) !== '') {
    respond(200, ['ok' => true, 'message' => 'Thanks — your message is on its way.']);
}

// --- Minimum fill time ------------------------------------------------------
// A human needs a few seconds to write a message. The form stamps the time it
// was rendered; anything faster than this is scripted. Ignored when the stamp
// is missing, so a no-JavaScript submit still works.
$stamp = (int) ($_POST['ts'] ?? 0);
if ($stamp > 0 && (time() - $stamp) < 3) {
    respond(200, ['ok' => true, 'message' => 'Thanks — your message is on its way.']);
}

// --- Rate limit (per IP, sliding hour) --------------------------------------
$dataDir = dirname(__DIR__, 2) . '/verbapress-mail-data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0700, true);
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
// Hash the address: enough to rate limit, without keeping visitors' IPs on disk.
$bucket = $dataDir . '/rate-' . hash('sha256', $ip) . '.json';

$sent = [];
if (is_file($bucket)) {
    $decoded = json_decode((string) @file_get_contents($bucket), true);
    if (is_array($decoded)) {
        $sent = array_values(array_filter($decoded, static fn ($t) => is_int($t) && $t > time() - 3600));
    }
}

$perIp  = (int) ($config['max_per_ip_per_hour'] ?? 5);
$global = (int) ($config['max_per_hour'] ?? 60);

if (count($sent) >= $perIp) {
    respond(429, ['ok' => false, 'error' => 'Too many messages from this connection. Please try again later.']);
}

$globalBucket = $dataDir . '/rate-global.json';
$globalSent = [];
if (is_file($globalBucket)) {
    $decoded = json_decode((string) @file_get_contents($globalBucket), true);
    if (is_array($decoded)) {
        $globalSent = array_values(array_filter($decoded, static fn ($t) => is_int($t) && $t > time() - 3600));
    }
}
if (count($globalSent) >= $global) {
    respond(429, ['ok' => false, 'error' => 'The contact form is busy right now. Please try again later.']);
}

// --- Validate ---------------------------------------------------------------
$name    = trim((string) ($_POST['name'] ?? ''));
$email   = trim((string) ($_POST['email'] ?? ''));
$subject = trim((string) ($_POST['subject'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

if ($name === '' || mb_strlen($name) > 100) {
    respond(422, ['ok' => false, 'error' => 'Please enter your name.']);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    respond(422, ['ok' => false, 'error' => 'Please enter a valid email address.']);
}
if (mb_strlen($message) < 10) {
    respond(422, ['ok' => false, 'error' => 'Please write a slightly longer message.']);
}
if (mb_strlen($message) > 5000) {
    respond(422, ['ok' => false, 'error' => 'That message is too long.']);
}
if (mb_strlen($subject) > 150) {
    $subject = mb_substr($subject, 0, 150);
}

// No header injection: control characters never belong in a one-line field.
foreach (['name' => $name, 'email' => $email] as $field => $value) {
    if (preg_match('/[\r\n\0]/', $value)) {
        respond(422, ['ok' => false, 'error' => 'That input contains characters we cannot accept.']);
    }
}

// --- Cloudflare Turnstile ---------------------------------------------------
// Enabled by setting turnstile_secret in the config. The widget on the page
// fills cf-turnstile-response with a single-use token; we check it server-side
// before anything is written to disk or mailed.
$turnstileSecret = (string) ($config['turnstile_secret'] ?? '');
if ($turnstileSecret !== '') {
    $token = (string) ($_POST['cf-turnstile-response'] ?? '');
    if ($token === '') {
        respond(400, ['ok' => false, 'error' => 'Please complete the verification check and try again.']);
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_POSTFIELDS     => http_build_query([
            'secret'   => $turnstileSecret,
            'response' => $token,
            'remoteip' => $ip,
        ]),
    ]);
    $verifyBody = curl_exec($ch);
    curl_close($ch);

    $verify = json_decode((string) $verifyBody, true);
    if (!is_array($verify) || empty($verify['success'])) {
        respond(400, ['ok' => false, 'error' => 'The verification check did not pass. Please try again.']);
    }
}

// --- Record the attempt -----------------------------------------------------
$sent[] = time();
$globalSent[] = time();
@file_put_contents($bucket, json_encode($sent), LOCK_EX);
@file_put_contents($globalBucket, json_encode($globalSent), LOCK_EX);

// --- Compose ----------------------------------------------------------------
$host = parse_url('https://' . ($_SERVER['HTTP_HOST'] ?? 'verba.mwmworld.net'), PHP_URL_HOST) ?: 'verba.mwmworld.net';

$subjectLine = $subject !== '' ? $subject : 'Website contact form';
$body = "New message from the VerbaPress contact form.\n\n"
      . "Name:    {$name}\n"
      . "Email:   {$email}\n"
      . "Subject: {$subjectLine}\n"
      . 'Sent:    ' . gmdate('Y-m-d H:i:s') . " UTC\n"
      . "Site:    https://{$host}\n\n"
      . "Message:\n" . wordwrap($message, 78, "\n", true) . "\n";

$encodedSubject = '=?UTF-8?B?' . base64_encode($subjectLine) . '?=';

// --- SMTP -------------------------------------------------------------------
/**
 * Minimal SMTP client: EHLO, optional STARTTLS, optional AUTH LOGIN, one message.
 *
 * @param array<string,mixed> $config
 * @return array{0:bool,1:string} ok, error text
 */
function smtpSend(array $config, string $to, string $subject, string $body, string $replyTo, string $fromName): array
{
    $host   = (string) $config['host'];
    $port   = (int) ($config['port'] ?? 587);
    $secure = (string) ($config['secure'] ?? 'tls'); // 'tls' = STARTTLS, 'ssl' = implicit
    $from   = (string) $config['from_email'];
    $user   = (string) ($config['username'] ?? '');
    $pass   = (string) ($config['password'] ?? '');

    $context = stream_context_create([
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host],
    ]);
    $target = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;

    $socket = @stream_socket_client($target, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if ($socket === false) {
        return [false, "connection failed: {$errstr}"];
    }
    stream_set_timeout($socket, 15);

    /** Read a (possibly multi-line) SMTP reply. */
    $read = static function () use ($socket): string {
        $reply = '';
        while (($line = fgets($socket, 2048)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $reply;
    };

    /** Send a command and return its reply code, or fail. */
    $say = static function (string $command = '') use ($socket, $read): array {
        if ($command !== '') {
            fwrite($socket, $command . "\r\n");
        }
        $reply = $read();

        return [(int) substr(trim($reply), 0, 3), $reply];
    };

    $fail = static function (string $step, string $reply) use ($socket): array {
        @fwrite($socket, "QUIT\r\n");
        @fclose($socket);

        return [false, $step . ': ' . trim(preg_replace('/\s+/', ' ', $reply) ?? '')];
    };

    [$code, $reply] = $say();
    if ($code !== 220) {
        return $fail('greeting', $reply);
    }

    $hostname = gethostname() ?: 'localhost';
    [$code, $reply] = $say("EHLO {$hostname}");
    if ($code !== 250) {
        return $fail('ehlo', $reply);
    }

    if ($secure === 'tls') {
        [$code, $reply] = $say('STARTTLS');
        if ($code !== 220) {
            return $fail('starttls', $reply);
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return $fail('tls handshake', 'encryption could not be started');
        }
        [$code, $reply] = $say("EHLO {$hostname}");
        if ($code !== 250) {
            return $fail('ehlo after tls', $reply);
        }
    }

    if ($user !== '') {
        [$code, $reply] = $say('AUTH LOGIN');
        if ($code !== 334) {
            return $fail('auth', $reply);
        }
        [$code, $reply] = $say(base64_encode($user));
        if ($code !== 334) {
            return $fail('auth user', $reply);
        }
        [$code, $reply] = $say(base64_encode($pass));
        if ($code !== 235) {
            return $fail('auth password', $reply);
        }
    }

    [$code, $reply] = $say("MAIL FROM:<{$from}>");
    if ($code !== 250) {
        return $fail('mail from', $reply);
    }

    [$code, $reply] = $say("RCPT TO:<{$to}>");
    if ($code !== 250 && $code !== 251) {
        return $fail('rcpt to', $reply);
    }

    [$code, $reply] = $say('DATA');
    if ($code !== 354) {
        return $fail('data', $reply);
    }

    $headers = [
        'From: ' . sprintf('"%s"', addcslashes($fromName, '"\\')) . " <{$from}>",
        "To: <{$to}>",
        "Reply-To: <{$replyTo}>",
        "Subject: {$subject}",
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];

    $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    // Dot-stuffing: a line that starts with a period would end the DATA block.
    $data = preg_replace('/^\./m', '..', $data) ?? $data;

    fwrite($socket, $data . "\r\n.\r\n");
    [$code, $reply] = $say();
    if ($code !== 250) {
        return $fail('send', $reply);
    }

    $say('QUIT');
    @fclose($socket);

    return [true, ''];
}

[$sentOk, $smtpError] = smtpSend(
    $config,
    (string) $config['to_email'],
    $encodedSubject,
    $body,
    $email,
    (string) ($config['from_name'] ?? 'VerbaPress website'),
);

if (!$sentOk) {
    error_log('[verba-contact] send failed: ' . $smtpError);
    respond(502, ['ok' => false, 'error' => 'Sorry — the message could not be sent right now. Please try again in a moment.']);
}

respond(200, ['ok' => true, 'message' => 'Thanks — your message has been sent. We will reply by email.']);
