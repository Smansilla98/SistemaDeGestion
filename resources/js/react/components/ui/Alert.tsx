import type { ReactNode } from 'react';
import type { Tone } from './Badge';

export function Alert({ tone = 'info', title, children }: { tone?: Tone; title?: string; children?: ReactNode }) {
    // role="alert" para los errores: los lectores de pantalla lo anuncian sin foco.
    const role = tone === 'danger' ? 'alert' : 'status';
    return (
        <div className={`ds-alert ds-alert--${tone}`} role={role}>
            {title ? <strong className="ds-alert__title">{title}</strong> : null}
            {children ? <div className="ds-alert__body">{children}</div> : null}
        </div>
    );
}
