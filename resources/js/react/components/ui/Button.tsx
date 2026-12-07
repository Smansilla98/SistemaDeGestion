import type { ButtonHTMLAttributes } from 'react';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger';
export type ButtonSize = 'md' | 'lg';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    /** Muestra un indicador y bloquea el botón mientras una acción está en curso. */
    loading?: boolean;
}

/** `size="lg"` garantiza un área táctil de 44px (uso operativo: mesas, pedidos, cocina). */
export function Button({ variant = 'primary', size = 'md', loading = false, disabled, className, children, ...rest }: ButtonProps) {
    const classes = ['ds-btn', `ds-btn--${variant}`, size === 'lg' ? 'ds-btn--lg' : '', className ?? ''].filter(Boolean).join(' ');
    return (
        <button type="button" className={classes} disabled={disabled || loading} aria-busy={loading || undefined} {...rest}>
            {loading ? <span className="ds-spinner" aria-hidden="true" /> : null}
            <span>{children}</span>
        </button>
    );
}
