export function Spinner({ label = 'Cargando' }: { label?: string }) {
    return (
        <span className="ds-spinner-wrap" role="status">
            <span className="ds-spinner" aria-hidden="true" />
            <span className="ds-visually-hidden">{label}</span>
        </span>
    );
}
