import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FiGift, FiMapPin, FiMinus, FiPlus, FiShoppingBag, FiTrash2 } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import ArtworkCard from '../components/ArtworkCard';
import Alert from '../components/ui/Alert';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import SecuredDelivery from '../components/SecuredDelivery';
import { useT } from '../lib/i18n';

const options = { preserveScroll: true, preserveState: true };

function Line({ line, giftFee }) {
    const { t, n, taka, date } = useT();
    const [busy, setBusy] = useState(false);
    const send = (method, data = {}) => router[method](`/cart/items/${line.id}`, data, {
        ...options, onStart: () => setBusy(true), onFinish: () => setBusy(false),
    });
    const remove = () => router.delete(`/cart/items/${line.id}`, {
        ...options, onStart: () => setBusy(true), onFinish: () => setBusy(false),
    });
    const art = line.artwork;

    return (
        <li className={`flex gap-4 py-5 ${busy ? 'opacity-60' : ''}`} aria-busy={busy}>
            <Link href={art?.url ?? '#'} className='w-24 shrink-0 overflow-hidden rounded bg-paper-200 sm:w-28'>
                <ArtImage src={art?.image_url} alt={art?.title ?? ''} className='aspect-[4/5] w-full object-cover' />
            </Link>
            <div className='min-w-0 flex-1'>
                <div className='flex items-start justify-between gap-3'>
                    <div className='min-w-0'>
                        <Link href={art?.url ?? '#'} className='block truncate font-display text-lg font-semibold hover:text-sage-700'>{art?.title ?? t('Artwork')}</Link>
                        {art?.artist && <p className='truncate text-sm text-ink-muted'>{art.artist}</p>}
                        {line.variant && <p className='text-xs text-ink-muted'>{t(line.variant)}</p>}
                    </div>
                    <Price amount={line.available ? line.line_total : line.price} className={`shrink-0 text-lg ${line.available ? '' : 'text-ink-muted line-through'}`} />
                </div>

                {line.note === 'unavailable' && <Alert tone='danger' className='mt-3'>{t('This artwork has been sold or taken down. Remove it to continue.')}</Alert>}
                {line.note === 'lowered' && <Alert tone='warning' className='mt-3'>{t('Fewer copies are left now, so we lowered the quantity.')}</Alert>}
                {line.note === 'offer_ended' && <Alert tone='warning' className='mt-3'>{t('Your offer for this artwork has ended, so it is back at its normal price.')}</Alert>}
                {line.offer && <p className='mt-2 text-xs text-sage-800'>{t('Your accepted offer (normal price :price). Buy by :time.', { price: taka(line.offer.list_price), time: date(line.offer.expires_at) })}</p>}

                <div className='mt-3 flex flex-wrap items-center justify-between gap-3'>
                    {line.available && line.max > 1 ? (
                        <div className='flex items-center rounded border border-paper-400' role='group' aria-label={t('Quantity')}>
                            <button type='button' className='p-2 disabled:opacity-40' disabled={busy || line.quantity <= 1}
                                onClick={() => send('patch', { quantity: line.quantity - 1 })} aria-label={t('One less')}><FiMinus aria-hidden /></button>
                            <span className='min-w-8 text-center tabular-nums' aria-live='polite'>{n(line.quantity)}</span>
                            <button type='button' className='p-2 disabled:opacity-40' disabled={busy || line.quantity >= line.max}
                                onClick={() => send('patch', { quantity: line.quantity + 1 })} aria-label={t('One more')}><FiPlus aria-hidden /></button>
                        </div>
                    ) : line.available ? <span className='text-sm text-ink-muted'>{t('One of a kind')}</span> : <span />}
                    <button type='button' onClick={remove} disabled={busy} className='inline-flex items-center gap-1 text-sm text-ink-muted underline hover:text-danger-text'>
                        <FiTrash2 aria-hidden /> {t('Remove')}
                    </button>
                </div>

                {line.available && giftFee > 0 && (
                    <label className='mt-3 flex cursor-pointer items-center gap-2 text-sm'>
                        <input type='checkbox' checked={line.gift_wrap} disabled={busy} onChange={(e) => send('patch', { gift_wrap: e.target.checked })}
                            className='rounded border-paper-400 text-sage-600 focus:ring-sage-500' />
                        <FiGift aria-hidden className='text-clay-600' /> {t('Gift wrap (+:fee each)', { fee: taka(giftFee) })}
                    </label>
                )}
            </div>
        </li>
    );
}

const selectClass = 'mt-1 block w-full rounded border border-paper-400 bg-white px-3 py-2 text-sm text-ink '
    + 'focus:border-sage-600 focus:outline-none focus:ring-2 focus:ring-sage-200';

/** Where to deliver: a saved address, or (for guests and new customers) just the district. */
function Destination({ destination, addresses, districts }) {
    const { t } = useT();
    const signedIn = Boolean(usePage().props.auth?.user);
    const choose = (params) => router.get('/cart', params, { ...options, replace: true, only: ['cart', 'destination'] });

    if (addresses.length > 0) {
        return (
            <div className='mb-4'>
                <label htmlFor='cart-address' className='text-sm text-ink-muted'>{t('Deliver to')}</label>
                <select id='cart-address' className={selectClass} value={destination?.address_id ?? ''}
                    onChange={(e) => choose({ address: e.target.value })}>
                    {!destination?.address_id && <option value='' disabled>{t('Choose an address')}</option>}
                    {addresses.map((a) => (
                        <option key={a.id} value={a.id}>
                            {[a.label || a.recipient_name, [a.area, a.upazila, a.district_name].filter(Boolean).join(', ')].join(' — ')}
                        </option>
                    ))}
                </select>
                <Link href='/addresses' className='mt-1 inline-block text-xs text-sage-700 underline'>{t('Manage addresses')}</Link>
            </div>
        );
    }

    return (
        <div className='mb-4'>
            <label htmlFor='cart-district' className='text-sm text-ink-muted'>{t('Delivery district')}</label>
            <select id='cart-district' className={selectClass} value={destination?.district ?? ''}
                onChange={(e) => choose({ district: e.target.value })}>
                <option value='' disabled>{t('Choose your district')}</option>
                {districts.map((division) => (
                    <optgroup key={division.value} label={division.label}>
                        {division.districts.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                    </optgroup>
                ))}
            </select>
            {signedIn && <Link href='/addresses?return=cart' className='mt-1 inline-block text-xs text-sage-700 underline'>{t('Save a delivery address')}</Link>}
        </div>
    );
}

function DeliveryRows({ cart }) {
    const { t, n } = useT();
    const delivery = cart.delivery;
    if (!delivery) {
        return <div className='flex justify-between text-ink-muted'><dt>{t('Delivery')}</dt><dd>{t('Choose a district')}</dd></div>;
    }
    const fragile = delivery.parcels.some((p) => p.fragile);

    return (
        <>
            <div className='flex justify-between'>
                <dt>
                    {t('Delivery')}
                    <span className='block text-xs text-ink-muted'>
                        <FiMapPin aria-hidden className='mr-1 inline' />
                        {delivery.district_name} · {t(delivery.zone === 'inside_dhaka' ? 'Inside Dhaka' : 'Outside Dhaka')}
                    </span>
                </dt>
                <dd><Price amount={delivery.total} /></dd>
            </div>
            {delivery.parcels.length > 1 && (
                <div className='rounded bg-white/70 p-3 text-xs text-ink-muted'>
                    <p className='mb-1'>{t('Each artist sends their own parcel (:count parcels):', { count: n(delivery.parcels.length) })}</p>
                    <ul className='space-y-1'>
                        {delivery.parcels.map((p, i) => (
                            <li key={i} className='flex justify-between gap-2'>
                                <span className='truncate'>{p.artist}{p.fragile ? ` · ${t('fragile')}` : ''}</span>
                                <Price amount={p.total} />
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {fragile && <p className='text-xs text-ink-muted'>{t('Includes extra packing for fragile work (glass or sculpture).')}</p>}
            <SecuredDelivery delivery={delivery} />
        </>
    );
}

export default function Cart({ cart, recent = [], destination = null, addresses = [], districts = [] }) {
    const { t, n } = useT();
    const blocked = cart.lines.some((line) => !line.available);
    const { errors, auth } = usePage().props;

    return (
        <Container className='py-10 md:py-14'>
            <Head title={t('Your cart')} />
            <h1 className='mb-8 border-b border-paper-300 pb-6 text-4xl font-semibold md:text-5xl'>{t('Your cart')}</h1>
            <Alert tone='danger' className='mb-6'>{errors?.cart}</Alert>

            {cart.lines.length === 0 ? (
                <div className='flex flex-col items-center py-12 text-center'>
                    <FiShoppingBag aria-hidden className='text-5xl text-paper-400' />
                    <p className='mt-4 text-lg'>{t('Your cart is empty.')}</p>
                    <Button href='/shop' className='mt-6'>{t('Browse artworks')}</Button>
                </div>
            ) : (
                <div className='grid gap-10 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]'>
                    <ul className='divide-y divide-paper-300 border-b border-paper-300'>
                        {cart.lines.map((line) => <Line key={line.id} line={line} giftFee={cart.gift_wrap_fee} />)}
                    </ul>

                    <aside className='h-fit rounded-md bg-paper-100 p-6 lg:sticky lg:top-28' aria-label={t('Order summary')}>
                        <h2 className='mb-4 text-2xl font-semibold'>{t('Order summary')}</h2>
                        <Destination destination={destination} addresses={addresses} districts={districts} />
                        <dl className='space-y-2 text-sm'>
                            <div className='flex justify-between'>
                                <dt>{t(cart.count === 1 ? ':count artwork' : ':count artworks', { count: n(cart.count) })}</dt>
                                <dd><Price amount={cart.subtotal} /></dd>
                            </div>
                            {cart.gift_wrap_total > 0 && (
                                <div className='flex justify-between'><dt>{t('Gift wrap')}</dt><dd><Price amount={cart.gift_wrap_total} /></dd></div>
                            )}
                            <DeliveryRows cart={cart} />
                            <div className='flex justify-between border-t border-paper-300 pt-3 text-base font-semibold'>
                                <dt>{t('Total')}</dt><dd><Price amount={cart.total} className='text-xl' /></dd>
                            </div>
                        </dl>
                        {blocked ? (
                            <Button size='lg' block className='mt-6' disabled>{t('Checkout')}</Button>
                        ) : (
                            <Button size='lg' block className='mt-6' href={auth?.user ? '/checkout' : '/checkout/guest'}>{t('Checkout')}</Button>
                        )}
                        {blocked && <p className='mt-3 text-center text-xs text-ink-muted'>{t('Remove the unavailable artworks first.')}</p>}
                        <Link href='/shop' className='mt-4 block text-center text-sm text-sage-700 underline'>{t('Continue shopping')}</Link>
                    </aside>
                </div>
            )}

            {recent.length > 0 && (
                <section className='mt-16 border-t border-paper-300 pt-10'>
                    <h2 className='mb-6 text-2xl font-semibold md:text-3xl'>{t('Recently viewed')}</h2>
                    <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6'>
                        {recent.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
                    </div>
                </section>
            )}
        </Container>
    );
}
