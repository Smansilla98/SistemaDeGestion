import { createRoot, type Root } from 'react-dom/client';
import { ErrorBoundary } from '../components/feedback/ErrorBoundary';
import { SessionProvider } from '../contexts/SessionContext';
import { islands as defaultIslands, type IslandComponent } from './registry';

export const ISLAND_SELECTOR = '[data-react-island]';
const MOUNTED_ATTR = 'data-react-mounted';

/** Parsea data-react-props. Un JSON inválido no tumba la página: se avisa y se usan props vacías. */
export function parseProps(raw: string | undefined, name = 'desconocida'): Record<string, unknown> {
    if (!raw) return {};
    try {
        const value: unknown = JSON.parse(raw);
        if (value && typeof value === 'object' && !Array.isArray(value)) return value as Record<string, unknown>;
    } catch {
        // cae al aviso de abajo
    }
    console.warn(`[react-island:${name}] data-react-props no es un objeto JSON válido.`);
    return {};
}

/** Monta cada isla del documento una sola vez. Devuelve los roots para poder desmontarlos en tests. */
export function mountIslands(root: ParentNode = document, registry: Record<string, IslandComponent> = defaultIslands): Root[] {
    const mounted: Root[] = [];

    root.querySelectorAll<HTMLElement>(ISLAND_SELECTOR).forEach((element) => {
        if (element.hasAttribute(MOUNTED_ATTR)) return;

        const name = element.dataset.reactIsland ?? '';
        const Component = registry[name];
        if (!Component) {
            console.warn(`[react-island] isla desconocida: "${name}".`);
            return;
        }

        element.setAttribute(MOUNTED_ATTR, '');
        const props = parseProps(element.dataset.reactProps, name);
        const reactRoot = createRoot(element);
        reactRoot.render(
            <ErrorBoundary name={name}>
                <SessionProvider>
                    <Component {...props} />
                </SessionProvider>
            </ErrorBoundary>,
        );
        mounted.push(reactRoot);
    });

    return mounted;
}
