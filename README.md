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

`src/data/home.json` → `compatibleWith.items` holds one entry per brand, with a
light and a dark logo path. The logos are complete lockups: the brand mark plus
the wordmark in one SVG, fixed at 40 units tall so the strip keeps a single
optical size while each logo keeps its own ratio.

They are generated, not hand-drawn. `public/compat/icons/` holds the marks
(official plugin icons from the WordPress.org asset directory, monograms where
no icon exists) and:

```bash
node tools/build-compat-logos.mjs
```

pairs each mark with its name and writes `public/compat/<slug>.svg` and
`<slug>-dark.svg`. The mark is inlined as a data URI because an SVG loaded
through `<img>` may not fetch external files. To use an official logo instead,
replace the two files for that slug — nothing else changes.
