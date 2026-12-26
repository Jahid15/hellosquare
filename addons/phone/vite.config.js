// Builds the office phone's browser code into public/js (shipped with the add-on and served by the core's
// addon-asset route, so shops never build anything). In this folder: npm install && npm run build
import { defineConfig } from 'vite';
import { fileURLToPath } from 'node:url';

const here = fileURLToPath(new URL('.', import.meta.url));

export default defineConfig({
    root: here,
    publicDir: false,
    build: {
        outDir: here + 'public/js',
        emptyOutDir: true,
        target: 'es2020',
        rollupOptions: {
            input: here + 'resources/js/entry.js',
            output: { entryFileNames: 'phone.js', chunkFileNames: '[name]-[hash].js', format: 'es' },
        },
    },
});
