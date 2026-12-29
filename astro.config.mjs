import { defineConfig } from 'astro/config';

export default defineConfig({
  site: 'https://verba.mwmworld.net',
  compressHTML: true,
  build: {
    format: 'directory'
  }
});
