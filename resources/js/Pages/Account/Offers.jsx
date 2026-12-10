import { Head, Link, router, usePage } from '@inertiajs/react';
import { FiTag } from 'react-icons/fi';
import ArtImage from '../../components/ArtImage';
import Alert from '../../components/ui/Alert';
import Badge from '../../components/ui/Badge';
import Button from '../../components/ui/Button';
import PageHeader from '../../components/ui/PageHeader';
import Pagination from '../../components/ui/Pagination';
import Price from '../../components/ui/Price';
import { useT } from '../../lib/i18n';
import { OFFER_STATUS, when } from '../../lib/dealStatus';

export default function Offers({ offers }) {
    const { t, locale } = useT();
    const { errors } = usePage().props;
    const items = offers.data ?? [];
    const post = (url) => router.post(url, {}, { preserveScroll: true });

    return (
        <div className='flex justify-center px-4 py-10 md:py-14'>
            <Head title={t('My offers')} />
            <div className='w-full max-w-3xl'>
                <PageHeader eyebrow={t('Account')} title={t('My offers')} className='mb-6' />
                {errors.offer && <Alert tone='danger' className='mb-4'>{errors.offer}</Alert>}
                {items.length === 0 ? (
                    <div className='rounded-md border border-dashed border-paper-400 p-10 text-center'>
                        <FiTag aria-hidden className='mx-auto text-3xl text-ink-soft' />
                        <p className='mt-3 text-ink-muted'>{t('No offers yet. On an artwork, choose “Make an offer” to suggest your price.')}</p>
                    </div>
                ) : (
                    <ul className='space-y-3'>
                        {items.map((o) => {
                            const [label, tone] = OFFER_STATUS[o.status] ?? [o.status, 'neutral'];
                            return (
                                <li key={o.id} className='rounded-md border border-paper-300 bg-white p-4'>
                                    <div className='flex gap-3'>
                                        <ArtImage src={o.artwork?.image_url} alt='' className='aspect-[4/5] w-14 shrink-0 rounded object-cover' />
                                        <div className='min-w-0 flex-1'>
                                            <Link href={o.artwork?.url ?? '#'} className='block truncate font-medium hover:underline'>{o.artwork?.title}</Link>
                                            <p className='text-xs text-ink-muted'>{o.who}</p>
                                            <p className='mt-1 flex flex-wrap items-center gap-2 text-sm'>
                                                <Badge tone={tone}>{t(label)}</Badge>
                                                <span>{t('Your offer')} <Price amount={o.amount} /></span>
                                                <s className='text-xs text-ink-muted'><Price amount={o.list_price} className='font-normal' /></s>
                                            </p>
                                            {o.status === 'pending' && <p className='mt-1 text-xs text-ink-muted'>{t('The artist answers by :time.', { time: when(locale, o.expires_at) })}</p>}
                                            {o.counter_amount && <p className='mt-1 text-sm'>{t('Artist\'s final price')} <strong><Price amount={o.counter_amount} /></strong></p>}
                                            {o.status === 'countered' && o.note && <p className='mt-1 text-xs text-ink-muted'>{t('The artist wrote: :note', { note: o.note })}</p>}
                                            {o.status === 'countered' && (
                                                <Alert tone='warning' className='mt-2 text-xs'>{t('This is the artist\'s only final price. Accept or decline it by :time; you can\'t make another offer on this artwork.', { time: when(locale, o.expires_at) })}</Alert>
                                            )}
                                            {o.status === 'accepted' && <p className='mt-1 text-xs text-success-text'>{t('Buy it at this price by :time.', { time: when(locale, o.expires_at) })}</p>}
                                            {o.status === 'rejected' && o.note && <p className='mt-1 text-xs text-ink-muted'>{t('The artist wrote: :note', { note: o.note })}</p>}
                                        </div>
                                    </div>
                                    {o.status === 'countered' && (
                                        <div className='mt-3 flex flex-wrap gap-2'>
                                            <Button size='sm' onClick={() => post(`/offers/${o.id}/counter/accept`)}>{t('Accept the final price')}</Button>
                                            <Button size='sm' variant='ghost' onClick={() => post(`/offers/${o.id}/counter/decline`)}>{t('Decline')}</Button>
                                        </div>
                                    )}
                                    {['pending', 'accepted'].includes(o.status) && (
                                        <div className='mt-3 flex flex-wrap gap-2'>
                                            {o.status === 'accepted' && <Button size='sm' onClick={() => post(`/offers/${o.id}/cart`)}>{t('Buy at this price')}</Button>}
                                            <Button size='sm' variant='ghost' onClick={() => post(`/offers/${o.id}/withdraw`)}>{t('Withdraw')}</Button>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
                <Pagination links={offers.links} className='mt-6' />
            </div>
        </div>
    );
}
