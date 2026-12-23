import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Rate } from 'antd';
import { FiAlertTriangle, FiArrowLeft, FiAward, FiCreditCard, FiCheckCircle, FiClock, FiFileText, FiKey, FiMapPin, FiRotateCcw, FiShield, FiStar, FiXCircle } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import { useT } from '../lib/i18n';
import { RETURN_REASONS, RETURN_STATUS } from '../lib/ledger';
import { ORDER_STATUS, PARCEL_STATUS as PARCEL, PARCEL_STEP } from '../lib/orderStatus';

const WALLETS = { manual_bkash: 'bKash', manual_nagad: 'Nagad' };
/** An online order not paid yet (step 6.2): what happened, until when the pieces are kept, and the way to pay. */
function PayOnline({ order, online, locale }) {
    const { t, taka } = useT();
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    const pay = () => router.post(`/orders/${order.number}/pay`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    if (online.held) {
        return <p>{t('Your payment has arrived. Our team is checking it and will email you soon; please do not pay again.')}</p>;
    }
    return (
        <>
            <p className='font-semibold'>{online.tried ? t('The payment is not finished.') : t('This order is waiting for your payment.')}</p>
            {online.can_pay ? (
                <>
                    <p className='mt-1'>{t('We keep the artworks for you until :time. After that the order is cancelled.', { time: when(locale, online.until) })}</p>
                    {online.tried && <p className='mt-1'>{t('If you have just paid, wait a minute and reload this page.')}</p>}
                    {online.test && <p className='mt-1 text-amber-900'>{t('Test mode: no real money is taken. Do not enter a real card or PIN.')}</p>}
                    <Button className='mt-3' onClick={pay} loading={busy}><FiCreditCard aria-hidden /> {t('Pay :amount now', { amount: taka(order.grand_total - (order.deposit_total ?? 0)) })}</Button>
                </>
            ) : <p className='mt-1'>{t('The time to pay has ended. We are checking for a payment; if there is none, the order is cancelled.')}</p>}
            {errors?.pay && <p className='mt-2 text-danger-text' role='alert'>{errors.pay}</p>}
        </>
    );
}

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


const BOX = 'rounded border border-paper-400 bg-white px-3 py-2 text-sm focus:border-sage-600 focus:outline-none';
const FIELD = `mt-1 block w-full ${BOX}`;

/** Returns (step 4.3): where a return stands, or the form to ask for one while the window is open. */
function ReturnBox({ item, number, until }) {
    const { t, taka, date } = useT();
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: 'damaged', details: '', refund_to_type: 'bkash', refund_to_number: '', photos: [] });
    const r = item.return;
    if (r) {
        const [label, tone] = RETURN_STATUS[r.status] ?? [r.status, 'neutral'];
        return (
            <div className='mt-2 rounded-md bg-paper-100 p-3 text-xs'>
                <Badge tone={tone}>{t(label)}</Badge>
                {r.status === 'requested' && <p className='mt-1 text-ink-muted'>{t('Our team will look at it and email you within 2 working days.')}</p>}
                {r.status === 'approved' && <p className='mt-1'>{t('We will refund :amount to :account.', { amount: taka(r.amount), account: r.to })} {t('Please keep the artwork safe in its packing. Our team will call you to collect it, and we pay the courier; the money is sent once it is back.')}</p>}
                {r.status === 'received' && <p className='mt-1'>{t('We will refund :amount to :account.', { amount: taka(r.amount), account: r.to })} {t('The money is sent soon.')}</p>}
                {r.status === 'refunded' && <p className='mt-1'>{t('We sent :amount to :account.', { amount: taka(r.amount), account: r.to })} {t('Transaction ID: :reference', { reference: r.reference })}</p>}
                {r.note && <p className='mt-1 text-ink-muted'>{r.status === 'rejected' ? t('Reason: :note', { note: r.note }) : t('Note from our team: :note', { note: r.note })}</p>}
            </div>
        );
    }
    if (!item.can_return) {
        return null;
    }
    if (!open) {
        return (
            <button type='button' onClick={() => setOpen(true)} className='mt-2 inline-flex items-center gap-1 text-xs font-medium text-ink-muted underline-offset-2 hover:text-ink hover:underline'>
                <FiRotateCcw aria-hidden /> {t('Return this artwork')} · {t('until :date', { date: date(until) })}
            </button>
        );
    }
    const submit = (e) => {
        e.preventDefault();
        form.post(`/orders/${number}/items/${item.id}/return`, { forceFormData: true, preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    const err = (k) => form.errors[k] && <p className='mt-1 text-xs text-danger-text'>{form.errors[k]}</p>;
    const photoErr = Object.entries(form.errors).find(([k]) => k.startsWith('photos'))?.[1];

    return (
        <form onSubmit={submit} className='mt-3 space-y-3 rounded-md border border-paper-300 bg-paper-50 p-3 text-sm'>
            <p className='font-semibold'>{t('Return this artwork')}</p>
            <label className='block'>{t('What is wrong?')}
                <select className={FIELD} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)}>
                    {Object.entries(RETURN_REASONS).map(([k, v]) => <option key={k} value={k}>{t(v)}</option>)}
                </select>
            </label>
            <label className='block'>{t('Tell us what happened')}
                <textarea className={FIELD} rows={3} aria-label={t('Tell us what happened')} maxLength={1000} value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} />
                {err('details')}
            </label>
            <label className='block'>{t('Photos that show the problem (1 to 4)')}
                <input type='file' multiple accept='image/jpeg,image/png,image/webp' className='mt-1 block w-full text-xs'
                    onChange={(e) => form.setData('photos', Array.from(e.target.files).slice(0, 4))} />
                {photoErr && <p className='mt-1 text-xs text-danger-text'>{photoErr}</p>}
            </label>
            <fieldset className='min-w-0'>
                <legend>{t('Where should we send the money?')}</legend>
                <div className='mt-1 flex gap-2'>
                    <select className={`${BOX} w-28 shrink-0`} value={form.data.refund_to_type} onChange={(e) => form.setData('refund_to_type', e.target.value)} aria-label={t('Wallet')}>
                        <option value='bkash'>bKash</option><option value='nagad'>Nagad</option>
                    </select>
                    <input className={`${BOX} min-w-0 flex-1`} inputMode='numeric' maxLength={11} placeholder='01XXXXXXXXX' autoComplete='off'
                        value={form.data.refund_to_number} onChange={(e) => form.setData('refund_to_number', e.target.value.replace(/\D/g, ''))} aria-label={t('Mobile number')} />
                </div>
                {err('refund_to_number')}
            </fieldset>
            {err('return')}
            <p className='text-xs text-ink-muted'>{t('While we look into it, the artist is not paid for this artwork. If we accept, it may have to come back in its packing; we pay the courier.')}</p>
            <div className='flex flex-wrap gap-2'>
                <Button type='submit' size='sm' loading={form.processing}>{t('Ask to return it')}</Button>
                <Button type='button' size='sm' variant='outline' onClick={() => setOpen(false)}>{t('Back')}</Button>
            </div>
        </form>
    );
}

const REVIEW_STATUS = { pending: ['Waiting for our check', 'warning'], approved: ['Shown on the artwork page', 'success'], hidden: ['Not shown', 'danger'] };

/** Reviews (step 5.1): once the artwork has arrived, the buyer rates it, with words and up to 3 photos. */
function ReviewBox({ item, number }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const form = useForm({ rating: 0, title: '', body: '', photos: [] });
    const r = item.review;
    if (r) {
        const [label, tone] = REVIEW_STATUS[r.status] ?? [r.status, 'neutral'];
        return (
            <div className='mt-2 flex flex-wrap items-center gap-2 text-xs'>
                <span className='text-ink-muted'>{t('Your review')}</span>
                <Rate disabled value={r.rating} className='text-xs' />
                <Badge tone={tone}>{t(label)}</Badge>
                {r.status === 'hidden' && r.reason && <span className='w-full text-ink-muted'>{t('Reason: :note', { note: r.reason })}</span>}
            </div>
        );
    }
    if (!item.can_review) {
        return null;
    }
    if (!open) {
        return (
            <button type='button' onClick={() => setOpen(true)} className='mt-2 mr-4 inline-flex items-center gap-1 text-xs font-medium text-sage-700 underline-offset-2 hover:underline'>
                <FiStar aria-hidden /> {t('Write a review')}
            </button>
        );
    }
    const submit = (e) => {
        e.preventDefault();
        form.post(`/orders/${number}/items/${item.id}/review`, { forceFormData: true, preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    const err = (k) => form.errors[k] && <p className='mt-1 text-xs text-danger-text'>{form.errors[k]}</p>;
    const photoErr = Object.entries(form.errors).find(([k]) => k.startsWith('photos'))?.[1];

    return (
        <form onSubmit={submit} className='mt-3 space-y-3 rounded-md border border-paper-300 bg-paper-50 p-3 text-sm'>
            <p className='font-semibold'>{t('Write a review')}</p>
            <div>
                <span id={`rate-${item.id}`}>{t('Your rating')}</span>
                <div><Rate value={form.data.rating} onChange={(v) => form.setData('rating', v)} aria-labelledby={`rate-${item.id}`} /></div>
                {err('rating')}
            </div>
            <label className='block'>{t('Title (optional)')}
                <input className={FIELD} maxLength={120} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            </label>
            <label className='block'>{t('Your review')}
                <textarea className={FIELD} rows={4} maxLength={2000} placeholder={t('How does it look in person? How was the packing?')}
                    value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                {err('body')}
            </label>
            <label className='block'>{t('Photos (optional, up to 3)')}
                <input type='file' multiple accept='image/jpeg,image/png,image/webp' className='mt-1 block w-full text-xs'
                    onChange={(e) => form.setData('photos', Array.from(e.target.files).slice(0, 3))} />
                {photoErr && <p className='mt-1 text-xs text-danger-text'>{photoErr}</p>}
            </label>
            {err('review')}
            <p className='text-xs text-ink-muted'>{t('Our team checks every review before it shows. Phone numbers and links are hidden, and only your first name and initial are shown.')}</p>
            <div className='flex flex-wrap gap-2'>
                <Button type='submit' size='sm' loading={form.processing} disabled={!form.data.rating}>{t('Send review')}</Button>
                <Button type='button' size='sm' variant='outline' onClick={() => setOpen(false)}>{t('Back')}</Button>
            </div>
        </form>
    );
}

function when(locale, value) {
    return new Date(value).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
}

export default function OrderPlaced({ order, placed, number, canCancel, online = null }) {
    const { t, n, date, taka, locale } = useT();
    const [cancelling, setCancelling] = useState(false);
    const { errors } = usePage().props;
    const cancelled = order.status === 'cancelled';
    const cancel = () => {
        if (window.confirm(t('Cancel this order? The artworks go back on sale and this cannot be undone.'))) {
            router.post(`/orders/${order.number}/cancel`, {}, { preserveScroll: true, onStart: () => setCancelling(true), onFinish: () => setCancelling(false) });
        }
    };
    const cod = order.payment_method === 'cod';
    const manual = order.payment_method in WALLETS;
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
                    {online && !paid && order.status === 'pending' && <PayOnline order={order} online={online} locale={locale} />}
                    {cod && <p>{t('Cash on delivery: please keep :amount ready for the delivery person.', { amount: taka(order.grand_total - (order.deposit_total ?? 0)) })}</p>}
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
                    {!cod && paid && <p>{t('Payment received. Thank you!')}</p>}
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
                                <li key={j}>
                                    <div className='flex items-center gap-3'>
                                        <ArtImage src={item.image_url} alt='' className='aspect-[4/5] w-12 shrink-0 rounded object-cover' />
                                        <span className='min-w-0 flex-1 text-sm'>
                                            <span className='block truncate font-medium'>{item.title}</span>
                                            <span className='text-ink-muted'>× {n(item.quantity)}</span>
                                        </span>
                                        <Price amount={item.line_total} className='text-sm' />
                                    </div>
                                    {item.certificate && (
                                        <Link href={item.certificate.url} className='mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-sage-700 underline'>
                                            <FiAward aria-hidden /> {t('Certificate of Authenticity')}
                                        </Link>
                                    )}
                                    <ReviewBox item={item} number={order.number} />
                                    <ReturnBox item={item} number={order.number} until={parcel.return_until} />
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
                <dl className='mt-2 space-y-2 border-t border-paper-300 pt-4 text-sm'>
                    <div className='flex justify-between'><dt>{t('Subtotal')}</dt><dd><Price amount={order.subtotal} /></dd></div>
                    {order.discount_total > 0 && <div className='flex justify-between text-sage-800'><dt>{t('Coupon')}{order.coupon_code && <span className='ml-1 font-mono text-xs'>{order.coupon_code}</span>}</dt><dd>−<Price amount={order.discount_total} /></dd></div>}
                    {order.gift_wrap_total > 0 && <div className='flex justify-between'><dt>{t('Gift wrap')}</dt><dd><Price amount={order.gift_wrap_total} /></dd></div>}
                    <div className='flex justify-between'><dt>{t('Delivery')}</dt><dd><Price amount={order.shipping_total} /></dd></div>
                    {order.insurance_total > 0 && <div className='flex justify-between'><dt>{t('Transit insurance')}</dt><dd><Price amount={order.insurance_total} /></dd></div>}
                    <div className='flex justify-between border-t border-paper-300 pt-3 text-base font-semibold'>
                        <dt>{t('Total')}</dt><dd><Price amount={order.grand_total} className='text-xl' /></dd>
                    </div>
                    {order.deposit_total > 0 && (
                        <>
                            <div className='flex justify-between text-sage-800'><dt>{t('Advance already paid')}</dt><dd>−<Price amount={order.deposit_total} /></dd></div>
                            <div className='flex justify-between font-semibold'><dt>{t('Paid with this order')}</dt><dd><Price amount={order.grand_total - order.deposit_total} /></dd></div>
                        </>
                    )}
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
                    <p className='mb-3 text-sm text-ink-muted'>{online ? t('Changed your mind? You can cancel until you pay.') : t('Changed your mind? You can cancel until we call to confirm the order.')}</p>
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
