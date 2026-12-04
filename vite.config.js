import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/quality-form-modal.css',
                'resources/css/kalibrasi.css',
                'resources/js/app.js',
                'resources/css/dashboard.css',
                'resources/css/production-realtime.css',
                'resources/js/dashboard.js',
                'resources/js/production-realtime.js',
                'resources/js/production-board.js',
                'resources/js/alpine.js',
                'resources/js/foam-receiving.js',
                'resources/js/warehouse-foam.js',
                'resources/js/warehouse-foam-summary.js',
                'resources/js/scrim-receiving.js',
                'resources/js/warehouse-scrim.js',
                'resources/js/warehouse-scrim-summary.js',
                'resources/js/fabric-receiving.js',
                'resources/js/warehouse-fabric.js',
                'resources/js/warehouse-fabric-summary.js',
                'resources/js/warehouse-wip.js',
                'resources/js/warehouse-wip-summary.js',
                'resources/js/warehouse-finish-good.js',
                'resources/js/warehouse-finish-good-shipping.js',
                'resources/js/warehouse-finish-good-summary.js',
                'resources/js/join-wip.js',
                'resources/js/join-fabric.js',
                'resources/js/production-scan-report.js',
                'resources/js/maketory.js',
            ],
            refresh: true,
        }),
    ],
});
