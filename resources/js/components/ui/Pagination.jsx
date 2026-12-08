import { Link } from '@inertiajs/react';
import { useT } from '../../lib/i18n';

/** Laravel paginator links (`links` array), shown only when there is more than one page. */
export default function Pagination({ links = [], className = '' }) {
    const { t, n } = useT();
    if (links.length <= 3) return null;

    const label = (link, i) => {
        if (i === 0) return '‹';
        if (i === links.length - 1) return '›';
        return /^\d+$/.test(link.label) ? n(Number(link.label), { useGrouping: false }) : link.label;
    };

    return (
        <nav aria-label={t('Pages')} className={`flex flex-wrap items-center justify-center gap-1 ${className}`}>
            {links.map((link, i) => {
                const base = 'min-w-9 h-9 px-3 inline-flex items-center justify-center rounded text-sm';
                const aria = i === 0 ? t('Previous page') : i === links.length - 1 ? t('Next page') : undefined;
                if (!link.url) {
                    return <span key={i} aria-label={aria} className={`${base} text-ink-soft`}>{label(link, i)}</span>;
                }
                return (
                    <Link key={i} href={link.url} aria-label={aria}
                        aria-current={link.active ? 'page' : undefined}
                        className={`${base} ${link.active ? 'bg-ink text-white' : 'text-ink-muted hover:bg-paper-200 hover:text-ink'}`}>
                        {label(link, i)}
                    </Link>
                );
            })}
        </nav>
    );
}
