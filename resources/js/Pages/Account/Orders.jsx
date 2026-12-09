import { Head, Link } from '@inertiajs/react';
import { FiChevronRight, FiPackage } from 'react-icons/fi';
import ArtImage from '../../components/ArtImage';
import Badge from '../../components/ui/Badge';
import Button from '../../components/ui/Button';
import PageHeader from '../../components/ui/PageHeader';
import Pagination from '../../components/ui/Pagination';
import Price from '../../components/ui/Price';
import { useT } from '../../lib/i18n';
import { ORDER_STATUS } from '../../lib/orderStatus';

/** Shown for an order: "Delivered" once every parcel still going has arrived. */
function statusOf(order) {
    const going = order.parcels.filter((p) => p !== 'cancelled');
    if (order.status === 'processing' && going.length > 0 && going.every((p) => ['delivered', 'completed'].includes(p))) {
        return ['Delivered', 'success'];
    }
    return ORDER_STATUS[order.status] ?? [order.status, 'neutral'];
}

export default function Orders({ orders }) {
    const { t, n, date } = useT();
    const items = orders.data ?? [];

    return (
        <div className='flex justify-center px-4 py-10 md:py-14'>
            <Head title={t('My orders')} />
            <div className='w-full max-w-3xl'>
                <PageHeader eyebrow={t('Account')} title={t('My orders')} className='mb-6' />
                {items.length === 0 ? (
                    <div className='rounded-md border border-dashed border-paper-400 p-10 text-center'>
                        <FiPackage aria-hidden className='mx-auto text-3xl text-ink-soft' />
                        <p className='mt-3 text-ink-muted'>{t('You have not ordered anything yet.')}</p>
                        <Button href='/shop' className='mt-4'>{t('Browse the shop')}</Button>
                    </div>
                ) : (
                    <ul className='space-y-3'>
                        {items.map((order) => {
                            const [label, tone] = statusOf(order);
                            return (
                                <li key={order.number}>
                                    <Link href={`/orders/${order.number}`}
                                        className='flex items-center gap-3 rounded-md border border-paper-300 bg-white p-3 shadow-soft transition hover:border-sage-400 sm:gap-4 sm:p-4'>
                                        <span className='flex shrink-0 -space-x-4'>
                                            {order.images.slice(0, 3).map((src, i) => (
                                                <ArtImage key={i} src={src} alt='' className='aspect-[4/5] w-12 rounded border-2 border-white object-cover sm:w-14' />
                                            ))}
                                        </span>
                                        <span className='min-w-0 flex-1'>
                                            <span className='flex flex-wrap items-center gap-2'>
                                                <span className='font-mono text-sm font-semibold'>{order.number}</span>
                                                <Badge tone={tone}>{t(label)}</Badge>
                                            </span>
                                            <span className='mt-0.5 block truncate text-sm'>
                                                {order.title}{order.count > 1 && ` ${t('and :count more', { count: n(order.count - 1) })}`}
                                            </span>
                                            <span className='mt-0.5 block text-xs text-ink-muted'>{date(order.placed_at)}</span>
                                        </span>
                                        <span className='flex shrink-0 items-center gap-1 text-sm font-semibold'>
                                            <Price amount={order.grand_total} /> <FiChevronRight aria-hidden className='text-ink-soft' />
                                        </span>
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                )}
                <Pagination links={orders.links} className='mt-6' />
            </div>
        </div>
    );
}
