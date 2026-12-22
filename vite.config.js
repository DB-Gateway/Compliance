import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/dealer.css',
                'resources/css/workspace.css',
                'resources/css/inventory-worksheet.css',
                'resources/css/utilities.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
    ],
});
