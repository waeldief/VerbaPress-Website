<?php
/**
 * VerbaPress — contact form SMTP settings.
 *
 * This file belongs ABOVE the document root, at:
 *   /home/mwmworld/verbapress-mail-config.php
 * so it can never be fetched over HTTP. (public/contact/send.php finds it with
 * dirname(__DIR__, 2).)
 *
 * Sender rules for this setup:
 *   - verba.mwmworld.net has "v=spf1 -all" and DMARC p=reject, so the From
 *     address must NOT be @verba.mwmworld.net — that mail would be rejected.
 *   - Use an address on a domain that already sends, e.g. @mwmworld.com or
 *     @mwmworld.net, sent through that domain's SMTP server.
 *
 * With Google Workspace: turn on 2-Step Verification, create an App Password
 * (myaccount.google.com/apppasswords), then use smtp.gmail.com:587 with STARTTLS.
 * Also enable DKIM in the Google Admin console and publish the TXT record it
 * gives you, otherwise Gmail itself will treat the mail as unauthenticated.
 */
return [
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'secure'     => 'tls',            // 'tls' = STARTTLS (587), 'ssl' = implicit (465)

    // Credentials of the mailbox that actually sends the message.
    'username'   => 'YOUR_MAILBOX_USERNAME',
    'password'   => 'YOUR_APP_PASSWORD',

    // What the recipient sees in the From line — must be on a sending domain.
    'from_email' => 'YOUR_FROM_ADDRESS',
    'from_name'  => 'VerbaPress Website',

    // Where the message is delivered.
    'to_email'   => 'web@mwmworld.com',

    // Abuse limits: messages per hashed IP per hour, and overall per hour.
    'max_per_ip_per_hour' => 5,
    'max_per_hour'        => 60,

    // Cloudflare Turnstile. The secret is checked here; the matching site key
    // goes in src/data/contact.json so the page can render the widget.
    // Leave the secret empty to run on the honeypot + rate limit alone.
    'turnstile_secret'    => '',
];
