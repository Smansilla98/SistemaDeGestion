import { Component, type ErrorInfo, type ReactNode } from 'react';
import { Alert } from '../ui/Alert';
import { Button } from '../ui/Button';

interface Props {
    children: ReactNode;
    /** Nombre de la isla para el mensaje y para los logs. */
    name?: string;
}

interface State {
    error: Error | null;
}

/** Aísla un fallo de una isla: el resto de la página Blade sigue funcionando. */
export class ErrorBoundary extends Component<Props, State> {
    state: State = { error: null };

    static getDerivedStateFromError(error: Error): State {
        return { error };
    }

    componentDidCatch(error: Error, info: ErrorInfo): void {
        console.error(`[react-island:${this.props.name ?? 'desconocida'}]`, error, info.componentStack);
    }

    render() {
        if (!this.state.error) return this.props.children;
        return (
            <Alert tone="danger" title="Este módulo no pudo cargarse">
                <p>Recargá la página. Si vuelve a pasar, avisá al administrador.</p>
                <Button variant="secondary" onClick={() => window.location.reload()}>
                    Recargar
                </Button>
            </Alert>
        );
    }
}
