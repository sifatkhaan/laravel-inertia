import { Link } from '@inertiajs/react';
import { useT } from '../../lib/i18n';

/** Wordmark: বর্ণবিলাস with the Latin name underneath. */
export default function Logo({ light = false, className = '' }) {
    const { t } = useT();
    return (
        <Link href="/" className={`inline-flex shrink-0 flex-col leading-none ${className}`} aria-label={t('Borno Bilash home')}>
            <span className={`font-bangla-display text-2xl font-semibold ${light ? 'text-white' : 'text-ink'}`}>বর্ণবিলাস</span>
            <span className={`mt-1 whitespace-nowrap text-[0.65rem] font-medium uppercase tracking-[0.3em] ${light ? 'text-white/70' : 'text-sage-700'}`}>Borno Bilash</span>
        </Link>
    );
}
