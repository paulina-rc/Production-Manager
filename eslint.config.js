import js from '@eslint/js';
import globals from 'globals';

export default [
  { ignores: ['dist/', '**/vendor/'] },
  js.configs.recommended,
  {
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'module',
      globals: globals.browser, // window, document, fetch…
    },
    rules: {
      eqeqeq: 'error', // obliga a usar ===, para evitar comparaciones raras
      'no-var': 'error', // solo let y const
      'prefer-const': 'error',
    },
  },
  {
    // vite.config.js corre en Node al compilar, no en el navegador.
    files: ['vite.config.js'],
    languageOptions: { globals: globals.node },
  },
];
