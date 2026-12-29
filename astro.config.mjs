import { defineConfig } from 'astro/config';

export default defineConfig({
  site: 'https://verbapress.example',
  compressHTML: true,
  build: {
    format: 'directory'
  }
});
