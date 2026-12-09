import { Head } from '@inertiajs/react';
import { FiHeart } from 'react-icons/fi';
import ArtworkCard from '../components/ArtworkCard';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Pagination from '../components/ui/Pagination';
import { useT } from '../lib/i18n';

export default function Wishlist({ items, unavailable = [] }) {
    const { t, n } = useT();
    const total = items.meta?.total ?? 0;

    return (
        <Container className='py-10 md:py-14'>
            <Head title={t('Saved artworks')} />
            <div className='mb-8 flex items-end justify-between gap-4 border-b border-paper-300 pb-6'>
                <h1 className='text-4xl font-semibold md:text-5xl'>{t('Saved artworks')}</h1>
                <p className='shrink-0 text-sm text-ink-muted'>{t(total === 1 ? ':count artwork' : ':count artworks', { count: n(total) })}</p>
            </div>

            {items.data.length === 0 ? (
                <div className='flex flex-col items-center py-12 text-center'>
                    <FiHeart aria-hidden className='text-5xl text-paper-400' />
                    <p className='mt-4 text-lg'>{t('Nothing saved yet.')}</p>
                    <p className='mt-1 text-sm text-ink-muted'>{t('Tap the heart on any artwork to keep it here.')}</p>
                    <Button href='/shop' className='mt-6'>{t('Browse artworks')}</Button>
                </div>
            ) : (
                <>
                    <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6'>
                        {items.data.map((artwork) => (
                            <div key={artwork.id} className={unavailable.includes(artwork.id) ? 'opacity-60' : ''}>
                                <ArtworkCard artwork={artwork} />
                                {unavailable.includes(artwork.id) && <Badge className='mt-2'>{t('No longer in the shop')}</Badge>}
                            </div>
                        ))}
                    </div>
                    <Pagination links={items.meta?.links} className='mt-10' />
                </>
            )}
        </Container>
    );
}
