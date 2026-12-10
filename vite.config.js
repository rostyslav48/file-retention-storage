import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            // Page scripts (upload.js, files.js) are imported by app.js: with Turbo Drive the head is loaded once.
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    build: {
        // The pdf.js chunk (~510 kB) only loads when a PDF preview opens (dynamic import in resources/js/preview), so
        // Vite's 500 kB notice about it is noise. 600 kB still flags a first-load chunk that grows that large.
        chunkSizeWarningLimit: 600,
    },
});
