# Handoff — VerbaPress website

Last updated: 2026-12-29

## What this is

Marketing site for the VerbaPress WordPress multilingual plugin.

| | |
| --- | --- |
| Live | https://verba.mwmworld.net |
| Repo | https://github.com/waeldief/VerbaPress-Website (public, `main`) |
| Stack | Astro 5 static build + Sveltia CMS at `/admin/` |
| Host | cPanel, FTP `ftp.mwmworld.com`, dir `/home/mwmworld/verba.mwmworld.net/` (FTP root is the home dir, so the FTP path is `/verba.mwmworld.net/`) |
| Deploy | GitHub Actions → FTP on every push to `main` |
| CDN/DNS | Cloudflare in front of the origin |

## How the moving parts fit

```
CMS save (/admin/)  ->  commit to main  ->  GitHub Actions (npm ci, build)
   -> FTP-Deploy-Action uploads dist/  ->  live in ~40s
```

- `.github/workflows/deploy.yml` — build + upload. Secrets: `FTP_HOST`,
  `FTP_USERNAME`, `FTP_PASSWORD`.
- `dist/.htaccess` is **excluded** from the upload on purpose: the live
  `.htaccess` also carries a cPanel-generated PHP block. When the site rules in
  `public/.htaccess` change, the live file has to be re-merged by hand
  (cPanel block from the backup + `public/.htaccess`) and uploaded over FTP.
- `dangerous-clean-slate: false`, so `/Docs/`, `index.php`, `php.ini`,
  `.user.ini` are never deleted. `/Docs/` is a separate Next.js export that
  lives at the same document root — do not touch it.
- Backups of the earlier remote `.htaccess` are in
  `C:/WinTools/AI_Projects/deep-flash/_deploy-backup/verba.mwmworld.net/`.

## Credentials and where they live

| Secret | Location |
| --- | --- |
| FTP host/user/pass | GitHub repo secrets (deploy) and the local ftp note file |
| GitHub OAuth client id | `verba-oauth-config.php` above the webroot |
| GitHub OAuth client secret | same file |
| SMTP username / app password | `verbapress-mail-config.php` above the webroot |
| Turnstile secret | same file |
| Turnstile site key (public) | `src/data/contact.json` |
| `verbapress-oauth-config.php`, `verbapress-mail-config.php` | gitignored locally, never in the repo |

Files above the webroot live in `/home/mwmworld/` — one level above the site
folder, so they cannot be fetched over HTTP (verified: 404).

## What is done

### Site and CMS
- Astro site (8 pages) building to static files; brand SVGs, one CSS bundle.
- Sveltia CMS at `/admin/` and a GitHub OAuth proxy at `/oauth/` (PHP, two
  endpoints: `auth.php` starts the flow with a state cookie, `callback.php`
  checks state, exchanges the code, verifies the token against `GET /user` and
  `GET /repos/{repo}` with write permission, then posts it to the CMS window).
- CMS edits save to `main` and the deploy workflow publishes them.
- Repo is public; the OAuth app requires `scope=repo` only if it goes private
  again.

### Contact form
- `/contact/` page + `public/contact/send.php`.
- Guards, in order: honeypot → 3s minimum fill time → **Cloudflare Turnstile**
  (token verified server-side) → per-IP 5/hour + 60/hour cap → field validation
  that refuses control characters.
- Sends over SMTP (built-in client, no library) through Google Workspace as
  `w@mwmworld.com` to `web@mwmworld.com`.
- Rate-limit buckets are stored as a SHA-256 of the IP; no raw IP on disk.
- The footer "Contact" link and the `/about/#contact` card point at the form.

### Compatibility strip
- Marquee on the home page: 19 real plugin logos (WordPress.org assets),
  60px tall, infinite loop with a duplicated track, pauses on hover, no motion
  under `prefers-reduced-motion`.
- Names are `title`/`alt` on the images; no text beside the logo.
- Logos are served from `public/compat/icons/` with a content hash on the URL
  (`?v=…`) because the host caches images for a month and a replaced file would
  otherwise keep showing the old copy behind Cloudflare.

### Keeping search engines out (staging)
Three layers, so an already-linked URL cannot land in an index:
- `public/robots.txt` → `User-agent: *` / `Disallow: /` **and** `Disallow: /*`.
- `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet` on every response
  (set in the live `.htaccess`), plus a `<meta name="robots">` tag in the page head.
- Cloudflare's *Bot Preference Sync* also prepends its own block with
  `Allow: /`, and a crawler resolves an allow/disallow tie in Allow's favour —
  which is why the bare `Disallow: /` alone was not enough. `Disallow: /*` is
  one character longer, so it wins. Verified with a robots.txt matcher against
  the live file: `/`, `/contact/`, `/admin/`, `/docs/index.html` → DISALLOWED.
- Turning sync off in the dashboard was not reachable; it is not required.

### Security headers (live `.htaccess`)
- `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options: DENY`,
  `Permissions-Policy`, `Content-Security-Policy` (Google Fonts, inline
  scripts, unpkg + jsDelivr + api.github.com + githubstatus for `/admin`,
  challenges.cloudflare.com for Turnstile, blob: images and manifest).
- Verified in a browser: no CSP violations on `/` or `/admin/`.

### DNS and mail authentication
- `verba.mwmworld.net` TXT `v=spf1 -all` (the host sends no mail).
- `_dmarc.verba.mwmworld.net` TXT `v=DMARC1; p=reject; rua=mailto:web@mwmworld.com`.
- `mwmworld.net` TXT `v=spf1 ip4:65.98.19.111 include:_spf.google.com ~all`.
- DKIM for `mwmworld.com` is published in Google Admin —
  `google._domainkey.mwmworld.com` resolves (`v=DKIM1; k=rsa; p=MIIB…`),
  confirmed 2026-12-29.

## What is next

1. **Confirm the form mail is DKIM-signed.** DKIM now resolves for
   `google._domainkey.mwmworld.com`; send one message from `/contact/` and
   check that the delivered copy shows `dkim=pass` and `dmarc=pass` in its
   headers (Gmail: Show original).
2. **Consider tightening DMARC on `mwmworld.com`** from `p=none` to
   `p=quarantine` once a week of reports shows only your own mail passing.
3. **Re-run the site scan** (`red.run.cloud`) to confirm every finding is
   closed on the current build: X-Frame-Options, CSP, Permissions-Policy are
   live; SPF and DMARC are on `verba.mwmworld.net`; the form mail needs a
   delivered copy checked for `dkim=pass`.
4. **Content pass**: the `/about/` page still has placeholder cards for the
   privacy policy, terms of use and licensing text; the docs link in the nav
   points at `/Docs/` which is the separate export.
5. **Optional**: move the two config files above the webroot into a single
   `verbapress-config.php` if more endpoints appear; `git similarity` currently
   keeps OAuth and mail settings apart.
6. **If the repo flips back to private**: nothing to change in the CMS — it
   already requests `scope=repo`.
7. **When the site goes public**: remove the `X-Robots-Tag` line and the
   `<meta name="robots">` tag, and change `robots.txt` to `Allow: /`. Also
   disable Cloudflare's Bot Preference Sync then, or the injected
   `Allow: /` becomes the only rule that matters.

## Quick checks

```bash
# Is the site up and are the headers there?
curl -sS -D - -o /dev/null https://verba.mwmworld.net/ | grep -iE 'x-frame|content-security|permissions-policy'

# Last deploy
gh run list --workflow=deploy.yml --limit 3

# Rebuild and preview locally
npm ci && npm run build && npm run preview -- --port 4399
```
