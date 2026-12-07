import type { HTMLAttributes, ReactNode } from 'react';

export interface CardProps extends HTMLAttributes<HTMLDivElement> {
    title?: string;
    actions?: ReactNode;
}

export function Card({ title, actions, className, children, ...rest }: CardProps) {
    return (
        <section className={['ds-card', className ?? ''].filter(Boolean).join(' ')} {...rest}>
            {title || actions ? (
                <header className="ds-card__header">
                    {title ? <h2 className="ds-card__title">{title}</h2> : <span />}
                    {actions ? <div className="ds-card__actions">{actions}</div> : null}
                </header>
            ) : null}
            <div className="ds-card__body">{children}</div>
        </section>
    );
}
