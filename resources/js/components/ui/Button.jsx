import { Link } from '@inertiajs/react';

const VARIANTS = {
    // Terracotta: the one action we want people to take (buy, save, submit).
    primary: 'bg-clay-600 text-white hover:bg-clay-700 shadow-soft',
    // Sage: supporting actions.
    secondary: 'bg-sage-600 text-white hover:bg-sage-700 shadow-soft',
    outline: 'border border-ink/20 bg-white text-ink hover:border-sage-600 hover:text-sage-700',
    ghost: 'text-ink-muted hover:bg-paper-200 hover:text-ink',
    danger: 'bg-danger-text text-white hover:brightness-90',
};

const SIZES = {
    sm: 'h-8 px-3 text-sm',
    md: 'h-10 px-5 text-[0.95rem]',
    lg: 'h-12 px-8 text-base',
};

/**
 * One button for the whole site. Pass `href` to render an Inertia link
 * (add `method="post"` for logout-style links).
 */
export default function Button({
    variant = 'primary', size = 'md', block = false, href, loading = false,
    className = '', children, disabled, type = 'button', ...props
}) {
    const classes = [
        'inline-flex items-center justify-center gap-2 rounded font-medium whitespace-nowrap',
        'transition duration-200 disabled:pointer-events-none disabled:opacity-50',
        VARIANTS[variant], SIZES[size], block ? 'w-full' : '', className,
    ].join(' ');

    if (href) {
        const asButton = props.method && props.method !== 'get';
        return (
            <Link href={href} as={asButton ? 'button' : 'a'} className={classes} {...props}>
                {children}
            </Link>
        );
    }

    return (
        <button type={type} className={classes} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
            {loading && <span className="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden />}
            {children}
        </button>
    );
}
