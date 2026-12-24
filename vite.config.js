// Configuración de Vite: sitio de varias páginas, sin framework.
import { existsSync, readdirSync } from 'node:fs';
import { relative, resolve } from 'node:path';
import { defineConfig } from 'vite';

const root = import.meta.dirname;

// Únicos lugares con páginas: la raíz y app/. Así una carpeta nueva
// (backend/, docs/…) nunca se publica por accidente.
const PAGE_DIRS = ['.', 'app'];

// Busca los .html para que una página nueva entre sola en la compilación.
// Con una lista a mano, la que se olvide no se publica y da 404.
function findPages() {
  const pages = {};
  for (const dir of PAGE_DIRS.filter((name) => existsSync(resolve(root, name)))) {
    for (const file of readdirSync(resolve(root, dir))) {
      if (!file.endsWith('.html')) continue;
      const path = resolve(root, dir, file);
      pages[relative(root, path).replaceAll('\\', '/').replace('.html', '')] = path;
    }
  }
  return pages;
}

export default defineConfig({
  // Si una página no existe, el servidor de desarrollo responde 404 como el
  // servidor real. Con el valor por defecto mostraría index.html, y un
  // enlace mal escrito pasaría sin notarse.
  appType: 'mpa',
  // En desarrollo la API corre aparte, con php -S (backend/public/router.php).
  // El proxy la deja en el mismo origen que las páginas y evita usar CORS.
  server: {
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    rollupOptions: { input: findPages() },
  },
});
