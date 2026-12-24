import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    // The tool lives in a folder of the site, so files are found beside each other and not from the root.
    base: './',
    plugins: [laravel({ input: ['resources/css/app.css', 'resources/js/app.tsx'], refresh: true }), react(), tailwindcss()],
    build: { chunkSizeWarningLimit: 600 },
    test: { include: ['resources/js/**/*.test.ts'], environment: 'node' },
});
