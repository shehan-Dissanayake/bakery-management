import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/storefront-home.css',
                'resources/js/storefront-home.js',
                'resources/css/storefront-shopping.css',
                'resources/js/storefront-shopping.js',
                'resources/css/internal-portal.css',
                'resources/js/walk-in-checkout.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
