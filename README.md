# VerbaPress Website

Static marketing site for the VerbaPress WordPress multi-language plugin.
Built with [Astro](https://astro.build) and edited through Sveltia CMS.

- Live (staging): https://verba.mwmworld.net
- Hosting: cPanel static hosting, deployed to `/home/mwmworld/verba.mwmworld.net/`

## Develop

```bash
npm install
npm run dev      # http://localhost:4321
```

## Build

```bash
npm run build    # outputs to dist/
```

`dist/` is a plain static folder (7 pages, one CSS bundle, brand SVGs) and is
what gets uploaded to the host. It is git-ignored.

## Content and CMS

All copy lives in `src/data/*.json` so the CMS can edit it without touching
markup:

| File | Page |
| --- | --- |
| `src/data/site.json` | Site settings, nav, footer |
| `src/data/home.json` | Home page |
| `src/data/addons.json` | Add-ons marketplace |
| `src/data/pricing.json` | Pricing page |
| `src/data/docs.json` | Docs page |

The CMS panel is at `/admin/` (`public/admin/config.yml`, Sveltia CMS with the
GitHub backend on `waeldief/VerbaPress-Website`, branch `main`). It can also
work against the local repository from `http://127.0.0.1:4321/admin/`.
Uploaded media goes to `public/images/` and is served from `/images/`.

### Sign in with GitHub (OAuth proxy)

Editing through `/admin/` needs an OAuth proxy. This repo ships a small PHP one
in `public/oauth/`, deployed at `https://verba.mwmworld.net/oauth/`:

| Endpoint | Role |
| --- | --- |
| `/oauth/auth.php` | Sets a one-time `state` cookie, redirects to GitHub |
| `/oauth/callback.php` | Verifies `state`, exchanges the code for a token server-side, posts it to the CMS window |

`admin/config.yml` points at it with `base_url: https://verba.mwmworld.net/oauth`
and `auth_endpoint: auth.php`.

The client id and secret are **not** in the repo. They live above the document
root, one level up from the site folder:

```
/home/mwmworld/verba-oauth-config.php
```

Copy `deploy/oauth-config.example.php` there and fill in the values from a GitHub
OAuth App configured as:

- Homepage URL: `https://verba.mwmworld.net`
- Authorization callback URL: `https://verba.mwmworld.net/oauth/callback.php`

The repository is private, so `scope` is `repo`. `public_repo` is narrower but
only reaches public repositories, which is what made the CMS answer "you don't
have access to the repository" — GitHub rejects `/repos/{owner}/{repo}` with 404
for a private repo the token cannot see.

The secret stays server-side through the whole flow; only the short-lived token
reaches the browser. Until the config file exists, `/oauth/auth.php` returns a
`503` explaining what is missing.

Before handing the token over, `callback.php` checks it against `GET /user` and
`GET /repos/{repo}` (with write permission). Sveltia only says "you don't have
access to the repository" when that call fails, so failing here prints the real
reason — wrong scope, wrong repo name, or a read-only account.

## Deploy

Upload the contents of `dist/` to `/verba.mwmworld.net/` over FTP, then upload
the merged `.htaccess`.

- `public/.htaccess` is **not** uploaded as-is: the host keeps a cPanel
  generated PHP block there, so the deployed file is the cPanel block plus the
  VerbaPress rules appended. Backups of the previous remote file are kept
  outside the repo.
- Do not delete `/Docs/` or `index.php` on the host; they belong to other apps
  running in the same document root.

## Compatibility strip logos

`src/data/home.json` → `compatibleWith.items` holds one entry per brand: a name
and a logo path. The strip shows the artwork at a fixed 60px height, keeps each
logo's own ratio, and puts the name in the image `title` (and `alt`) instead of
beside it. An entry with no logo is not rendered.

Logos live in `public/compat/icons/` as the brand marks, taken from the
WordPress.org plugin asset directory where the plugin publishes an icon and as
a plain monogram otherwise. Each URL is served with a content hash
(`?v=…`) because `public/compat/` carries a long cache header and a replaced
file would otherwise keep showing the old copy behind Cloudflare.

## Contact form

`/contact/` posts to `public/contact/send.php`. The endpoint is guarded by a
honeypot field, a minimum fill time, a per-IP sliding-hour limit and field
validation that refuses control characters; rate-limit buckets are keyed by a
SHA-256 of the address, so no visitor IP is stored.

It sends over SMTP using a small built-in client. Settings live above the
document root at `/home/mwmworld/verbapress-mail-config.php` (copy
`deploy/mail-config.example.php`) — the live site uses Google Workspace SMTP as
`w@mwmworld.com` with an App Password.

The From address must sit on a domain that sends mail: `verba.mwmworld.net`
carries `v=spf1 -all` and DMARC `p=reject`, so a From on that host would bounce.
`mwmworld.com` is the sending domain here.
