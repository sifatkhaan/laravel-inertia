import { Link } from '@inertiajs/react';

/** Laravel paginator links (`links` array), shown only when there is more than one page. */
export default function Pagination({ links = [], className = '' }) {
    if (links.length <= 3) return null;

    return (
        <nav aria-label="Pages" className={`flex flex-wrap items-center justify-center gap-1 ${className}`}>
            {links.map((link, i) => {
                const label = link.label.replace('&laquo;', '‹').replace('&raquo;', '›');
                const base = 'min-w-9 h-9 px-3 inline-flex items-center justify-center rounded text-sm';
                if (!link.url) {
                    return <span key={i} className={`${base} text-ink-soft`}>{label}</span>;
                }
                return (
                    <Link key={i} href={link.url} preserveScroll={false}
                        aria-current={link.active ? 'page' : undefined}
                        className={`${base} ${link.active ? 'bg-ink text-white' : 'text-ink-muted hover:bg-paper-200 hover:text-ink'}`}>
                        {label}
                    </Link>
                );
            })}
        </nav>
    );
}
