import { Head, Link, router } from '@inertiajs/react';
import { FiBell, FiBellOff, FiUsers } from 'react-icons/fi';
import ArtworkCard from '../../components/ArtworkCard';
import Button from '../../components/ui/Button';
import Container from '../../components/ui/Container';
import { useT } from '../../lib/i18n';

/** Artists someone follows and their newest work (step 5.3). */
export default function Following({ artists, artworks }) {
    const { t, n } = useT();
    const emails = (a, on) => router.patch(`/following/${a.slug}/emails`, { on }, { preserveScroll: true });
    const unfollow = (a) => router.delete(`/artists/${a.slug}/follow`, { preserveScroll: true });

    return (
        <Container className='py-10 md:py-14'>
            <Head title={t('Artists you follow')} />
            <div className='mb-8 flex items-end justify-between gap-4 border-b border-paper-300 pb-6'>
                <h1 className='text-3xl font-semibold md:text-5xl'>{t('Artists you follow')}</h1>
                <p className='shrink-0 text-sm text-ink-muted'>{n(artists.length)}</p>
            </div>
            {artists.length === 0 ? (
                <div className='flex flex-col items-center py-12 text-center'>
                    <FiUsers aria-hidden className='text-5xl text-paper-400' />
                    <p className='mt-4 text-lg'>{t('You are not following anyone yet.')}</p>
                    <p className='mt-1 text-sm text-ink-muted'>{t('Follow an artist on their page to hear about their new work.')}</p>
                    <Button href='/shop' className='mt-6'>{t('Browse artworks')}</Button>
                </div>
            ) : (
                <>
                    <ul className='grid gap-3 sm:grid-cols-2 lg:grid-cols-3'>
                        {artists.map((a) => (
                            <li key={a.slug} className='flex items-center gap-3 rounded-md border border-paper-300 bg-white p-3'>
                                {a.photo ? <img src={a.photo} alt='' className='h-12 w-12 shrink-0 rounded-full object-cover' />
                                    : <span className='h-12 w-12 shrink-0 rounded-full bg-paper-200' aria-hidden />}
                                <div className='min-w-0 flex-1'>
                                    <Link href={a.url} className='block truncate font-medium hover:underline'>{a.name}</Link>
                                    {a.district && <p className='truncate text-xs text-ink-muted'>{a.district}</p>}
                                    <div className='mt-1 flex flex-wrap gap-x-3 text-xs'>
                                        <button type='button' className='inline-flex items-center gap-1 underline' onClick={() => emails(a, !a.emails)}
                                            aria-pressed={a.emails}>
                                            {a.emails ? <><FiBell aria-hidden /> {t('Emails on')}</> : <><FiBellOff aria-hidden /> {t('Emails off')}</>}
                                        </button>
                                        <button type='button' className='text-ink-muted underline' onClick={() => unfollow(a)}>{t('Unfollow')}</button>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <h2 className='mb-6 mt-12 text-2xl font-semibold'>{t('New work from them')}</h2>
                    {artworks.length === 0 ? <p className='text-ink-muted'>{t('Nothing in the shop from them right now.')}</p> : (
                        <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6'>
                            {artworks.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
                        </div>
                    )}
                </>
            )}
        </Container>
    );
}
