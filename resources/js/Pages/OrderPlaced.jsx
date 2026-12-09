import { Head } from '@inertiajs/react';
import { FiAlertTriangle, FiCheckCircle, FiClock, FiMapPin } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import { useT } from '../lib/i18n';

const WALLETS = { manual_bkash: 'bKash', manual_nagad: 'Nagad' };
const COURIER = { pathao: 'Pathao', steadfast: 'Steadfast' };
// Where each parcel is, in the customer's words.
const PARCEL = {
    pending: ['Waiting for the artist', 'warning'], confirmed: ['Being packed', 'clay'], packed: ['Packed', 'clay'],
    picked_up: ['On the way', 'sage'], in_transit: ['On the way', 'sage'], out_for_delivery: ['Out for delivery', 'sage'],
    delivered: ['Delivered', 'success'], completed: ['Delivered', 'success'], cancelled: ['Cancelled', 'neutral'],
    delivery_failed: ['Delivery failed', 'danger'],
};

export default function OrderPlaced({ order, placed, number }) {
    const { t, n, date, taka } = useT();
    const manual = order.payment_method !== 'cod';
    const paid = order.payment_status === 'paid';
    const a = order.address;

    return (
        <Container className='max-w-3xl py-10 md:py-14'>
            <Head title={t('Order :number', { number: order.number })} />

            <div className='mb-8 text-center'>
                {placed && <FiCheckCircle aria-hidden className='mx-auto mb-3 text-5xl text-sage-600' />}
                <h1 className='text-3xl font-semibold md:text-4xl'>{placed ? t('Thank you! Your order is placed.') : t('Your order')}</h1>
                <p className='mt-2 text-ink-muted'>
                    {t('Order number')} <strong className='select-all font-mono text-ink'>{order.number}</strong>
                    {order.placed_at && <> · {date(order.placed_at)}</>}
                </p>
            </div>

            <section className={`mb-6 flex gap-3 rounded-md border p-4 sm:p-5 ${paid ? 'border-sage-300 bg-sage-50' : 'border-amber-300 bg-amber-50'}`}>
                {paid ? <FiCheckCircle aria-hidden className='mt-0.5 shrink-0 text-sage-700' /> : <FiClock aria-hidden className='mt-0.5 shrink-0 text-amber-800' />}
                <div className='text-sm'>
                    {!manual && <p>{t('Cash on delivery: please keep :amount ready for the delivery person.', { amount: taka(order.grand_total) })}</p>}
                    {manual && !paid && (
                        <>
                            <p className='font-semibold'>{t('We are checking your :name payment.', { name: WALLETS[order.payment_method] })}</p>
                            <p className='mt-1'>{t('Transaction ID')}: <span className='font-mono'>{order.transaction_id}</span>. {t('Once it matches our statement, the artists are asked to send your order.')}</p>
                            {number?.demo && (
                                <p className='mt-2 flex gap-2 text-amber-900'>
                                    <FiAlertTriangle aria-hidden className='mt-0.5 shrink-0' /> {t('This was paid to the demo number, so it is only a test order.')}
                                </p>
                            )}
                        </>
                    )}
                    {manual && paid && <p>{t('Payment received. Thank you!')}</p>}
                </div>
            </section>

            <section className='mb-6 rounded-md border border-paper-300 bg-white p-5 sm:p-6'>
                <h2 className='mb-1 text-xl font-semibold'>{t('What you ordered')}</h2>
                <p className='mb-4 text-sm text-ink-muted'>{t('Each artist packs and sends their own work, so it may come in :count parcels.', { count: n(order.parcels.length) })}</p>
                {order.parcels.map((parcel, i) => (
                    <div key={i} className='border-t border-paper-200 py-4 first:border-t-0 first:pt-0'>
                        <p className='mb-3 flex justify-between gap-3 text-sm'>
                            <span>{t('Parcel :number from :artist', { number: n(i + 1), artist: parcel.artist })}</span>
                            <span className='shrink-0 whitespace-nowrap text-ink-muted'>{t('Delivery')} <Price amount={parcel.charge} /></span>
                        </p>
                        {order.status !== 'pending' && (
                            <p className='-mt-1 mb-3 flex flex-wrap items-center gap-2 text-xs'>
                                <Badge tone={PARCEL[parcel.status]?.[1] ?? 'neutral'}>{t(PARCEL[parcel.status]?.[0] ?? parcel.status)}</Badge>
                                {parcel.tracking_number && (
                                    <span className='text-ink-muted'>{COURIER[parcel.courier] ?? t('Courier')} · {t('Tracking number')} <span className='font-mono text-ink'>{parcel.tracking_number}</span></span>
                                )}
                            </p>
                        )}
                        <ul className='space-y-3'>
                            {parcel.items.map((item, j) => (
                                <li key={j} className='flex items-center gap-3'>
                                    <ArtImage src={item.image_url} alt='' className='aspect-[4/5] w-12 shrink-0 rounded object-cover' />
                                    <span className='min-w-0 flex-1 text-sm'>
                                        <span className='block truncate font-medium'>{item.title}</span>
                                        <span className='text-ink-muted'>× {n(item.quantity)}</span>
                                    </span>
                                    <Price amount={item.line_total} className='text-sm' />
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
                <dl className='mt-2 space-y-2 border-t border-paper-300 pt-4 text-sm'>
                    <div className='flex justify-between'><dt>{t('Subtotal')}</dt><dd><Price amount={order.subtotal} /></dd></div>
                    {order.gift_wrap_total > 0 && <div className='flex justify-between'><dt>{t('Gift wrap')}</dt><dd><Price amount={order.gift_wrap_total} /></dd></div>}
                    <div className='flex justify-between'><dt>{t('Delivery')}</dt><dd><Price amount={order.shipping_total} /></dd></div>
                    <div className='flex justify-between border-t border-paper-300 pt-3 text-base font-semibold'>
                        <dt>{t('Total')}</dt><dd><Price amount={order.grand_total} className='text-xl' /></dd>
                    </div>
                </dl>
            </section>

            <section className='mb-8 rounded-md border border-paper-300 bg-white p-5 sm:p-6'>
                <h2 className='mb-3 text-xl font-semibold'>{t('Delivery address')}</h2>
                <p className='flex gap-2 text-sm'>
                    <FiMapPin aria-hidden className='mt-0.5 shrink-0' />
                    <span>
                        <strong>{a.recipient_name}</strong> · {a.phone}<br />
                        {a.address_line}, {[a.area, a.upazila, a.district_name].filter(Boolean).join(', ')}{a.postcode ? ` - ${a.postcode}` : ''}
                    </span>
                </p>
                {order.note && <p className='mt-3 text-sm text-ink-muted'>{t('Note')}: {order.note}</p>}
            </section>

            <div className='text-center'>
                <Button href='/shop' variant='outline'>{t('Continue shopping')}</Button>
            </div>
        </Container>
    );
}
