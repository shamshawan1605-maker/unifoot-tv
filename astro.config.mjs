import { defineConfig } from 'astro/config';
import { fileURLToPath } from 'node:url';
import { typoArticles } from './src/lib/typo.mjs';

// URL publique du site (canoniques, sitemap, Open Graph)
const SITE_URL = process.env.SITE_URL || 'https://unifoottv.fr';

export default defineConfig({
  site: SITE_URL,
  trailingSlash: 'always',
  build: { format: 'directory', inlineStylesheets: 'always' },
  compressHTML: true,
  markdown: { rehypePlugins: [typoArticles] },
  vite: {
    // Polices jamais écrites dans la page (« data: ») : la règle de sécurité du serveur les refuse
    build: { assetsInlineLimit: (f) => (/\.woff2?$/.test(f) ? false : undefined) },
    resolve: {
      alias: {
        '~': fileURLToPath(new URL('./src', import.meta.url)),
        '@config': fileURLToPath(new URL('./config', import.meta.url)),
      },
    },
  },
});
