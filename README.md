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

Online CMS editing via GitHub needs an OAuth app configured for the backend
(Sveltia CMS uses its own `/api/auth` redirect or a Cloudflare Worker proxy).

## Deploy

Upload the contents of `dist/` to `/verba.mwmworld.net/` over FTP, then upload
the merged `.htaccess`.

- `public/.htaccess` is **not** uploaded as-is: the host keeps a cPanel
  generated PHP block there, so the deployed file is the cPanel block plus the
  VerbaPress rules appended. Backups of the previous remote file are kept
  outside the repo.
- Do not delete `/Docs/` or `index.php` on the host; they belong to other apps
  running in the same document root.
