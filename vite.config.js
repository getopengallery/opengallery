import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/fonts.css',
                'resources/css/admin.css',
                'resources/js/app.js',
                'resources/js/image-dialogs.js',
                'resources/js/admin/uploads.js',
                'resources/js/admin/page.js',
            ],
            refresh: true,
        }),
    ],
});
