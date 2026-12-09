import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FiAlertTriangle, FiArrowLeft, FiCheckCircle, FiClock, FiFileText, FiKey, FiMapPin, FiShield, FiXCircle } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import { useT } from '../lib/i18n';
import { ORDER_STATUS, PARCEL_STATUS as PARCEL, PARCEL_STEP } from '../lib/orderStatus';

const WALLETS = { manual_bkash: 'bKash', manual_nagad: 'Nagad' };
const COURIER = { pathao: 'Pathao', steadfast: 'Steadfast' };

/** Valuable parcels (step 3.8): how it travels, the handover code while it is on its way, and "it arrived fine". */
function Secured({ parcel, number, locale }) {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    if (parcel.tier === 'standard') {
        return null;
    }
    const confirm = () => router.post(`/orders/${number}/parcels/${parcel.id}/received`, {}, {
        preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false),
    });

    return (
        <div className='mb-3 space-y-2 text-sm'>
            <p className='flex gap-2 text-xs text-sage-800'>
                <FiShield aria-hidden className='mt-0.5 shrink-0' />
                {parcel.tier === 'white_glove'
                    ? (parcel.handover_at
                        ? t('Handed to you in person on :time. Insured.', { time: when(locale, parcel.handover_at) })
                        : t('Handed to you in person at a time agreed with you. Insured.'))
                    : t('Secured delivery, insured.')}
            </p>
            {parcel.code && (
                <div className='rounded-md border border-sage-600 bg-sage-50 p-3'>
                    <p className='flex items-center gap-2 font-semibold'>
                        <FiKey aria-hidden /> {t('Handover code')}: <span className='font-mono text-lg tracking-widest'>{parcel.code}</span>
                    </p>
                    <p className='mt-1 text-xs text-ink-muted'>{t('Open the parcel and check the artwork first. Give this code only when you are happy with it. Our team will never ask for it on the phone.')}</p>
                </div>
            )}
            {parcel.can_confirm && (
                <div className='rounded-md bg-paper-100 p-3'>
                    <p className='mb-2 text-xs text-ink-muted'>{t('Did the artwork arrive in good condition? Tell us, so the artist can be paid.')}</p>
                    <Button size='sm' onClick={confirm} loading={busy}><FiCheckCircle aria-hidden /> {t('Yes, it arrived in good condition')}</Button>
                </div>
            )}
            {parcel.confirmed_at && <p className='text-xs text-sage-800'>{t('You confirmed it arrived in good condition.')}</p>}
        </div>
    );
}

function when(locale, value) {
    return new Date(value).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
}

export default function OrderPlaced({ order, placed, number, canCancel }) {
    const { t, n, date, taka, locale } = useT();
    const [cancelling, setCancelling] = useState(false);
    const { errors } = usePage().props;
    const cancelled = order.status === 'cancelled';
    const cancel = () => {
        if (window.confirm(t('Cancel this order? The artworks go back on sale and this cannot be undone.'))) {
            router.post(`/orders/${order.number}/cancel`, {}, { preserveScroll: true, onStart: () => setCancelling(true), onFinish: () => setCancelling(false) });
        }
    };
    const manual = order.payment_method !== 'cod';
    const paid = order.payment_status === 'paid';
    const a = order.address;

    return (
        <Container className='max-w-3xl py-10 md:py-14'>
            <Head title={t('Order :number', { number: order.number })} />

            {!placed && (
                <Link href='/orders' className='mb-4 inline-flex items-center gap-1 text-sm text-ink-muted hover:text-ink'><FiArrowLeft aria-hidden /> {t('My orders')}</Link>
            )}
            <div className='mb-8 text-center'>
                {placed && <FiCheckCircle aria-hidden className='mx-auto mb-3 text-5xl text-sage-600' />}
                <h1 className='text-3xl font-semibold md:text-4xl'>{placed ? t('Thank you! Your order is placed.') : t('Your order')}</h1>
                <p className='mt-2 text-ink-muted'>
                    {t('Order number')} <strong className='select-all font-mono text-ink'>{order.number}</strong>
                    {order.placed_at && <> · {date(order.placed_at)}</>}
                </p>
            </div>

            {cancelled ? (
                <section className='mb-6 flex gap-3 rounded-md border border-paper-400 bg-paper-100 p-4 text-sm sm:p-5'>
                    <FiXCircle aria-hidden className='mt-0.5 shrink-0' />
                    <p>{t('This order is cancelled.')}{paid && ` ${t('We will send your money back; the team will contact you.')}`}</p>
                </section>
            ) : (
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
                    {order.status !== 'pending' && <p className='mt-1 font-medium'>{t(ORDER_STATUS[order.status]?.[0] ?? order.status)}</p>}
                </div>
            </section>
            )}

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
                        <Secured parcel={parcel} number={order.number} locale={locale} />
                        {order.status !== 'pending' && parcel.steps.length > 1 && (
                            <ol className='mb-3 ml-1 space-y-1 border-l-2 border-paper-300 pl-3 text-xs' aria-label={t('Parcel history')}>
                                {parcel.steps.map((step, k) => (
                                    <li key={k} className={`flex justify-between gap-3 ${k === parcel.steps.length - 1 ? 'font-semibold text-ink' : 'text-ink-muted'}`}>
                                        <span>{t(PARCEL_STEP[step.to] ?? step.to)}</span><span className='shrink-0'>{when(locale, step.at)}</span>
                                    </li>
                                ))}
                            </ol>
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
                    {order.insurance_total > 0 && <div className='flex justify-between'><dt>{t('Transit insurance')}</dt><dd><Price amount={order.insurance_total} /></dd></div>}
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

            <div className='flex flex-wrap justify-center gap-3'>
                <a href={`/orders/${order.number}/invoice`} target='_blank' rel='noopener'
                    className='inline-flex h-10 items-center gap-2 rounded border border-ink/20 bg-white px-5 font-medium text-ink hover:border-sage-600 hover:text-sage-700'>
                    <FiFileText aria-hidden /> {t('Invoice')}
                </a>
                <Button href='/shop' variant='outline'>{t('Continue shopping')}</Button>
            </div>
            {canCancel && (
                <div className='mt-8 border-t border-paper-300 pt-6 text-center'>
                    <p className='mb-3 text-sm text-ink-muted'>{t('Changed your mind? You can cancel until we call to confirm the order.')}</p>
                    <button type='button' onClick={cancel} disabled={cancelling}
                        className='rounded px-4 py-2 text-sm font-medium text-danger-text underline-offset-2 hover:bg-danger-bg hover:underline disabled:opacity-50'>
                        {t('Cancel order')}
                    </button>
                    {errors?.order && <p className='mt-2 text-sm text-danger-text'>{errors.order}</p>}
                </div>
            )}
        </Container>
    );
}
