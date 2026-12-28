import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

// Blade convive con React Islands: el entry de React monta componentes en contenedores
// [data-react-island] (ver resources/js/react/islands/mount.tsx). Las rutas Laravel no cambian.
// Una vista que use islas hace: @push('react-entry') @viteReactRefresh @vite('resources/js/react/index.tsx') @endpush
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/fonts.css', 'resources/css/app.css', 'resources/js/app.js', 'resources/js/react/index.tsx'],
            refresh: true,
        }),
        react(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/react/**/*.test.{ts,tsx}'],
        setupFiles: ['resources/js/react/test/setup.ts'],
    },
});
