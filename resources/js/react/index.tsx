import { mountIslands } from './islands/mount';

/**
 * Entry de React para Vite. Se carga desde la layout Blade junto a app.js.
 * Expone `window.ConurbaniaReact.mountIslands` para montar islas que llegan por AJAX.
 */
declare global {
    interface Window {
        ConurbaniaReact?: { mountIslands: typeof mountIslands };
    }
}

window.ConurbaniaReact = { mountIslands };

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => mountIslands(document));
} else {
    mountIslands(document);
}
