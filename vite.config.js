import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.js', 'resources/js/upload.js', 'resources/js/files.js'],
            refresh: true,
        }),
    ],
});
