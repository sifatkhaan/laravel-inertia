import { router, usePage } from '@inertiajs/react';
import { FiHeart } from 'react-icons/fi';
import { useT } from '../lib/i18n';

/**
 * Heart that saves an artwork to the visitor's list (step 3.1). Guests are sent to sign in first.
 * `overlay` is the round button on artwork cards; otherwise a full-width outline button.
 */
export default function SaveButton({ artworkId, overlay = false, className = '' }) {
    const { t } = useT();
    const { props: { auth, saved = [] } } = usePage();
    const isSaved = saved.includes(artworkId);
    const label = isSaved ? t('Remove from saved') : t('Save for later');

    const toggle = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        const options = { preserveScroll: true, preserveState: true, only: ['saved', 'flash', 'errors', 'items', 'unavailable'] };
        isSaved ? router.delete(`/wishlist/${artworkId}`, options) : router.post(`/wishlist/${artworkId}`, {}, options);
    };

    const icon = isSaved ? <FiHeart aria-hidden className='fill-current text-clay-600' /> : <FiHeart aria-hidden />;

    if (overlay) {
        return (
            <button type='button' onClick={toggle} aria-pressed={isSaved} aria-label={label} title={label}
                className={`flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-lg text-ink shadow-soft hover:bg-white ${className}`}>
                {icon}
            </button>
        );
    }

    return (
        <button type='button' onClick={toggle} aria-pressed={isSaved}
            className={`inline-flex h-12 w-full items-center justify-center gap-2 rounded border border-ink/20 bg-white text-base font-medium text-ink hover:border-sage-600 hover:text-sage-700 ${className}`}>
            {icon} {isSaved ? t('Saved') : t('Save for later')}
        </button>
    );
}
