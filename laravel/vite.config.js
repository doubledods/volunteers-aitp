import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Builds into public/build/ with hashed file names and a manifest.json.
// The @vite directive in resources/views/app.blade.php reads that manifest,
// so pages always get the newest files after a build.
export default defineConfig(({ mode }) => ({
    plugins: [
        laravel({
            input: [
                'resources/css/main.scss',
                'resources/app.js',
            ],
            refresh: false,
        }),
    ],
    build: {
        // `npm run dev` (watch mode) adds source maps for debugging; `npm run build` doesn't
        sourcemap: mode === 'development',
    },
}));
