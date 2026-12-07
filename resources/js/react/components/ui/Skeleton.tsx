const WIDTHS = ['ds-skeleton__line--full', 'ds-skeleton__line--medium', 'ds-skeleton__line--short'] as const;

export function Skeleton({ lines = 3, label = 'Cargando…' }: { lines?: number; label?: string }) {
    return (
        <div className="ds-skeleton" role="status" aria-label={label}>
            {Array.from({ length: lines }, (_, i) => (
                <span key={i} className={`ds-skeleton__line ${WIDTHS[i % WIDTHS.length]}`} />
            ))}
        </div>
    );
}
