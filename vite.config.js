import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/panel.css',
                'resources/js/panel.js',
                'resources/js/page-address.js',
                // The visual page editor: its own screen, and the extra styles inside the page being edited.
                'resources/css/editor.css',
                'resources/css/editor-canvas.css',
                'resources/js/editor/main.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
