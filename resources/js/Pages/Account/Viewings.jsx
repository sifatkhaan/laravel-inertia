import { Head, Link, router, usePage } from '@inertiajs/react';
import { FiCalendar, FiMapPin } from 'react-icons/fi';
import ArtImage from '../../components/ArtImage';
import Alert from '../../components/ui/Alert';
import Badge from '../../components/ui/Badge';
import Button from '../../components/ui/Button';
import PageHeader from '../../components/ui/PageHeader';
import Pagination from '../../components/ui/Pagination';
import { useT } from '../../lib/i18n';
import { VIEWING_STATUS, when } from '../../lib/dealStatus';

export default function Viewings({ viewings }) {
    const { t, locale } = useT();
    const { errors } = usePage().props;
    const items = viewings.data ?? [];

    return (
        <div className='flex justify-center px-4 py-10 md:py-14'>
            <Head title={t('My viewings')} />
            <div className='w-full max-w-3xl'>
                <PageHeader eyebrow={t('Account')} title={t('My viewings')} className='mb-6' />
                {errors.viewing && <Alert tone='danger' className='mb-4'>{errors.viewing}</Alert>}
                {items.length === 0 ? (
                    <div className='rounded-md border border-dashed border-paper-400 p-10 text-center'>
                        <FiCalendar aria-hidden className='mx-auto text-3xl text-ink-soft' />
                        <p className='mt-3 text-ink-muted'>{t('No viewings yet. On an artwork, choose “See it in person” to ask the artist.')}</p>
                    </div>
                ) : (
                    <ul className='space-y-3'>
                        {items.map((v) => {
                            const [label, tone] = VIEWING_STATUS[v.status] ?? [v.status, 'neutral'];
                            return (
                                <li key={v.id} className='rounded-md border border-paper-300 bg-white p-4'>
                                    <div className='flex gap-3'>
                                        <ArtImage src={v.artwork?.image_url} alt='' className='aspect-[4/5] w-14 shrink-0 rounded object-cover' />
                                        <div className='min-w-0 flex-1 text-sm'>
                                            <Link href={v.artwork?.url ?? '#'} className='block truncate font-medium hover:underline'>{v.artwork?.title}</Link>
                                            <p className='text-xs text-ink-muted'>{v.who}</p>
                                            <p className='mt-1'><Badge tone={tone}>{t(label)}</Badge></p>
                                            {v.status === 'confirmed' ? (
                                                <>
                                                    <p className='mt-2 font-medium'>{when(locale, v.scheduled_at)}</p>
                                                    <p className='flex gap-1 text-ink-muted'><FiMapPin aria-hidden className='mt-0.5 shrink-0' /> {v.place}</p>
                                                </>
                                            ) : (
                                                <p className='mt-2 text-ink-muted'>{t('You asked for :time.', { time: when(locale, v.preferred_at) })}</p>
                                            )}
                                            {v.reply && <p className='mt-1 text-xs text-ink-muted'>{t('The artist wrote: :note', { note: v.reply })}</p>}
                                        </div>
                                    </div>
                                    {['requested', 'confirmed'].includes(v.status) && !v.past && (
                                        <Button size='sm' variant='ghost' className='mt-3' onClick={() => router.post(`/viewings/${v.id}/cancel`, {}, { preserveScroll: true })}>{t('Cancel')}</Button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
                <Pagination links={viewings.links} className='mt-6' />
            </div>
        </div>
    );
}
