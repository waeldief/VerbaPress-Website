<?php
/**
 * VerbaPress CMS — GitHub OAuth app credentials.
 *
 * This file belongs ABOVE the document root, at:
 *   /home/mwmworld/verba-oauth-config.php
 * i.e. one level above the site folder, so it is never served over HTTP.
 * (public/oauth/auth.php looks for it there with dirname(__DIR__, 2).)
 *
 * Where the values come from:
 *   GitHub > Settings > Developer settings > OAuth Apps > New OAuth App
 *     Application name:               VerbaPress CMS (verba.mwmworld.net)
 *     Homepage URL:                   https://verba.mwmworld.net
 *     Authorization callback URL:     https://verba.mwmworld.net/oauth/callback.php
 *   then "Generate a new client secret".
 *
 * Never commit the real file. This example holds placeholders only.
 */
return [
    'client_id'     => 'YOUR_GITHUB_OAUTH_CLIENT_ID',
    'client_secret' => 'YOUR_GITHUB_OAUTH_CLIENT_SECRET',
    'callback_url'  => 'https://verba.mwmworld.net/oauth/callback.php',

    // Scope of the token the CMS receives.
    //   'repo'        — required while the repository is private (full repo access)
    //   'public_repo' — narrower, but only works for a PUBLIC repository
    'scope'         => 'repo',

    // Owner/name of the repository the CMS writes to. callback.php verifies that
    // the signed-in account can actually push here before handing over the token.
    'repo'          => 'waeldief/VerbaPress-Website',
];
