import type { ReactNode } from 'react';

export function EmptyState({ title, description, action }: { title: string; description?: string; action?: ReactNode }) {
    return (
        <div className="ds-empty" role="status">
            <p className="ds-empty__title">{title}</p>
            {description ? <p className="ds-empty__description">{description}</p> : null}
            {action ? <div className="ds-empty__action">{action}</div> : null}
        </div>
    );
}
