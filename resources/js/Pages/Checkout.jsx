import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FiAlertTriangle, FiCheck, FiCreditCard, FiLock, FiMapPin, FiPlus, FiTag, FiTruck } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import { inputClass } from '../components/FormField';
import InputError from '../components/InputError';
import Alert from '../components/ui/Alert';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import SecuredDelivery from '../components/SecuredDelivery';
import { useT } from '../lib/i18n';

function Step({ number, title, children }) {
    return (
        <section className='rounded-md border border-paper-300 bg-white p-5 sm:p-6'>
            <h2 className='mb-4 flex items-center gap-3 text-xl font-semibold sm:text-2xl'>
                <span className='flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sage-600 text-sm text-white'>{number}</span>
                {title}
            </h2>
            {children}
        </section>
    );
}

function Choice({ checked, disabled, onChange, name, value, children }) {
    return (
        <label className={`flex cursor-pointer gap-3 rounded-md border p-4 transition ${checked ? 'border-sage-600 bg-sage-50 ring-1 ring-sage-600' : 'border-paper-300 hover:border-paper-400'} ${disabled ? 'cursor-not-allowed opacity-60' : ''}`}>
            <input type='radio' name={name} value={value} checked={checked} disabled={disabled} onChange={onChange}
                className='mt-1 h-4 w-4 shrink-0 accent-sage-600' />
            <span className='min-w-0 flex-1'>{children}</span>
        </label>
    );
}

const WALLETS = { manual_bkash: 'bKash', manual_nagad: 'Nagad' };

/** A coupon code (step 5.3). Not a form of its own: it sits inside the order form. */
function CouponBox({ coupon }) {
    const { t } = useT();
    const { errors } = usePage().props;
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState(false);
    const apply = () => {
        if (!code.trim()) return;
        router.post('/checkout/coupon', { code }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setCode('') });
    };
    if (coupon?.discount !== undefined) {
        return (
            <div className='flex items-center justify-between text-sage-800'>
                <dt className='flex items-center gap-1'><FiTag aria-hidden /> {t('Coupon')} <span className='font-mono text-xs'>{coupon.code}</span>
                    <button type='button' className='ml-1 text-xs text-ink-muted underline' onClick={() => router.delete('/checkout/coupon', { preserveScroll: true })}>{t('Remove')}</button>
                </dt>
                <dd>−<Price amount={coupon.discount} /></dd>
            </div>
        );
    }
    const message = errors.coupon || coupon?.error;
    if (!open && !message) {
        return <button type='button' className='text-sm text-sage-700 underline' onClick={() => setOpen(true)}>{t('Have a coupon?')}</button>;
    }
    return (
        <div>
            <label htmlFor='coupon' className='block text-sm'>{t('Coupon code')}</label>
            <div className='mt-1 flex gap-2'>
                <input id='coupon' className={`${inputClass} !mt-0 font-mono uppercase`} value={code} maxLength={40} autoComplete='off' spellCheck={false}
                    onChange={(e) => setCode(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); apply(); } }} />
                <Button type='button' size='sm' variant='secondary' loading={busy} onClick={apply}>{t('Apply')}</Button>
            </div>
            {message && <p className='mt-1 text-sm text-danger-text' role='alert'>{message}</p>}
        </div>
    );
}

export default function Checkout({ cart, addresses, addressId, numbers, codLimit, codAllowed, codValuable, noteMax, coupon, deposit = 0, online = null }) {
    const { t, n, taka } = useT();
    const { errors: pageErrors } = usePage().props;
    const form = useForm({
        address_id: addressId,
        method: online ? 'sslcommerz' : codAllowed ? 'cod' : 'manual_bkash',
        transaction_id: '',
        sender_number: '',
        note: '',
    });
    const manual = form.data.method in WALLETS;
    const payOnline = form.data.method === 'sslcommerz';
    const wallet = manual ? numbers[form.data.method] : null;
    const errors = { ...pageErrors, ...form.errors };

    const chooseAddress = (id) => {
        form.setData('address_id', id);
        router.get('/checkout', { address: id }, { preserveScroll: true, preserveState: true, replace: true, only: ['cart', 'addressId', 'coupon', 'codAllowed', 'codValuable', 'online'] });
    };
    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, address_id: addressId, expected_total: cart.total }));
        // Stay in place to show a mistake; start at the top of the order page.
        form.post('/checkout', { preserveScroll: (page) => Object.keys(page.props.errors ?? {}).length > 0 });
    };

    return (
        <Container className='py-10 md:py-14'>
            <Head title={t('Checkout')} />
            <h1 className='mb-8 border-b border-paper-300 pb-6 text-4xl font-semibold md:text-5xl'>{t('Checkout')}</h1>

            <form onSubmit={submit} noValidate className='grid gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]'>
                <div className='space-y-6'>
                    {(errors.cart || errors.total) && <Alert tone='danger'>{errors.cart || errors.total}</Alert>}

                    <Step number={n(1)} title={t('Delivery address')}>
                        {addresses.length === 0 ? (
                            <div className='rounded-md border border-dashed border-paper-400 p-5 text-center'>
                                <p className='mb-3 text-ink-muted'>{t('Add the address we should deliver to.')}</p>
                                <Button href='/addresses?return=checkout'><FiPlus aria-hidden /> {t('Add address')}</Button>
                            </div>
                        ) : (
                            <div className='grid gap-3 sm:grid-cols-2'>
                                {addresses.map((a) => (
                                    <Choice key={a.id} name='address' value={a.id} checked={addressId === a.id} onChange={() => chooseAddress(a.id)}>
                                        <span className='flex flex-wrap items-center gap-2 font-semibold'>
                                            {a.recipient_name}
                                            {a.label && <span className='rounded-full bg-paper-200 px-2 py-0.5 text-xs font-normal'>{a.label}</span>}
                                        </span>
                                        <span className='mt-1 block text-sm text-ink-muted'>
                                            {a.address_line}, {[a.area, a.upazila, a.district_name].filter(Boolean).join(', ')}
                                        </span>
                                        <span className='mt-1 block text-sm text-ink-muted'>{a.phone}</span>
                                    </Choice>
                                ))}
                                <Link href='/addresses?return=checkout'
                                    className='flex min-h-[5rem] items-center justify-center gap-2 rounded-md border border-dashed border-paper-400 p-4 text-sm text-sage-700 hover:border-sage-600'>
                                    <FiPlus aria-hidden /> {t('Add another address')}
                                </Link>
                            </div>
                        )}
                        <InputError message={errors.address_id} className='mt-2' />
                    </Step>

                    <Step number={n(2)} title={t('Payment')}>
                        <div className='space-y-3'>
                            {online && (
                                <Choice name='method' value='sslcommerz' checked={payOnline} onChange={() => form.setData('method', 'sslcommerz')}>
                                    <span className='flex items-center gap-2 font-semibold'><FiCreditCard aria-hidden /> {t('Pay online now')}</span>
                                    <span className='block text-sm text-ink-muted'>{t('Card, bKash, Nagad or bank, on the secure page of SSLCommerz. Your order goes ahead at once.')}</span>
                                </Choice>
                            )}
                            <Choice name='method' value='cod' checked={form.data.method === 'cod'} disabled={!codAllowed}
                                onChange={() => form.setData('method', 'cod')}>
                                <span className='font-semibold'>{t('Cash on delivery')}</span>
                                <span className='block text-sm text-ink-muted'>
                                    {codAllowed ? t('Pay the delivery person when the parcel arrives.')
                                        : codValuable ? t('Not for valuable artworks: they travel insured. Please pay with bKash or Nagad.')
                                            : t('Only for orders up to :amount. Please pay with bKash or Nagad.', { amount: taka(codLimit) })}
                                </span>
                            </Choice>
                            {Object.entries(WALLETS).map(([method, name]) => (
                                <Choice key={method} name='method' value={method} checked={form.data.method === method}
                                    onChange={() => form.setData('method', method)}>
                                    <span className='font-semibold'>{name}</span>
                                    <span className='block text-sm text-ink-muted'>{t('Send money from your :name app, then enter the Transaction ID.', { name })}</span>
                                </Choice>
                            ))}
                        </div>
                        <InputError message={errors.method} className='mt-2' />
                        {payOnline && (
                            <div className='mt-4 space-y-2 text-sm text-ink-muted'>
                                {online?.test && (
                                    <p className='flex gap-2 rounded border border-amber-300 bg-amber-50 p-3 text-amber-900'>
                                        <FiAlertTriangle aria-hidden className='mt-0.5 shrink-0' /> {t('Test mode: no real money is taken. Do not enter a real card or PIN.')}
                                    </p>
                                )}
                                <p>{t('We keep the artworks for you for :minutes minutes while you pay. We never see your card number or PIN.', { minutes: n(online?.minutes ?? 45) })}</p>
                            </div>
                        )}

                        {manual && (
                            <div className='mt-5 rounded-md bg-paper-100 p-4 sm:p-5'>
                                {wallet.demo && (
                                    <p className='mb-4 flex gap-2 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900'>
                                        <FiAlertTriangle aria-hidden className='mt-0.5 shrink-0' />
                                        {t('Demo number: the shop has not added its real number yet. Do not send real money to it.')}
                                    </p>
                                )}
                                <ol className='mb-4 list-decimal space-y-2 pl-5 text-sm'>
                                    <li>{t('Open :name and choose “Send Money”.', { name: WALLETS[form.data.method] })}</li>
                                    <li>
                                        {t('Send :amount to', { amount: taka(cart.total - deposit) })}{' '}
                                        <strong className='select-all font-mono text-base tracking-wide'>{wallet.number}</strong>
                                        {wallet.demo && <span className='ml-1 text-xs text-amber-800'>({t('demo')})</span>}
                                    </li>
                                    <li>{t('Copy the Transaction ID from the confirmation message and enter it below.')}</li>
                                </ol>
                                <div className='grid gap-x-4 sm:grid-cols-2'>
                                    <div className='mb-3'>
                                        <label htmlFor='transaction_id' className='text-sm text-ink-muted'>{t('Transaction ID')}</label>
                                        <input id='transaction_id' className={`${inputClass} font-mono uppercase`} autoComplete='off' maxLength={24}
                                            placeholder='9BX4K2M7QA' value={form.data.transaction_id}
                                            onChange={(e) => form.setData('transaction_id', e.target.value)} />
                                        <InputError message={errors.transaction_id} className='mt-1' />
                                    </div>
                                    <div className='mb-3'>
                                        <label htmlFor='sender_number' className='text-sm text-ink-muted'>{t('Sent from (your number)')}</label>
                                        <input id='sender_number' type='tel' inputMode='tel' className={inputClass} placeholder='01XXXXXXXXX'
                                            value={form.data.sender_number} onChange={(e) => form.setData('sender_number', e.target.value)} />
                                        <InputError message={errors.sender_number} className='mt-1' />
                                    </div>
                                </div>
                                <p className='text-xs text-ink-muted'>{t('We check every payment against our statement before the artists send your order.')}</p>
                            </div>
                        )}
                    </Step>

                    <Step number={n(3)} title={t('Note (optional)')}>
                        <textarea id='note' rows={3} maxLength={noteMax} className={inputClass} aria-label={t('Note (optional)')}
                            placeholder={t('Anything the artists or the delivery person should know')}
                            value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        <InputError message={errors.note} className='mt-1' />
                    </Step>
                </div>

                <aside className='h-fit rounded-md bg-paper-100 p-5 sm:p-6 lg:sticky lg:top-28' aria-label={t('Order summary')}>
                    <h2 className='mb-4 text-2xl font-semibold'>{t('Order summary')}</h2>
                    <ul className='mb-4 space-y-3'>
                        {cart.lines.map((line) => (
                            <li key={line.id} className='flex items-center gap-3'>
                                <span className='relative w-12 shrink-0'>
                                    <ArtImage src={line.artwork?.image_url} alt='' className='aspect-[4/5] w-full rounded object-cover' />
                                    {line.quantity > 1 && (
                                        <span className='absolute -right-2 -top-2 rounded-full bg-ink px-1.5 text-xs text-white'>{n(line.quantity)}</span>
                                    )}
                                </span>
                                <span className='min-w-0 flex-1 text-sm'>
                                    <span className='block truncate font-medium'>{line.artwork?.title}</span>
                                    <span className='block truncate text-ink-muted'>{line.artwork?.artist}</span>
                                </span>
                                <Price amount={line.line_total} className='text-sm' />
                            </li>
                        ))}
                    </ul>
                    <dl className='space-y-2 border-t border-paper-300 pt-4 text-sm'>
                        <div className='flex justify-between'><dt>{t('Subtotal')}</dt><dd><Price amount={cart.subtotal} /></dd></div>
                        {cart.gift_wrap_total > 0 && (
                            <div className='flex justify-between'><dt>{t('Gift wrap')}</dt><dd><Price amount={cart.gift_wrap_total} /></dd></div>
                        )}
                        <div className='flex justify-between'>
                            <dt>
                                {t('Delivery')}
                                {cart.delivery && (
                                    <span className='block text-xs text-ink-muted'>
                                        <FiMapPin aria-hidden className='mr-1 inline' />
                                        {cart.delivery.district_name} · {t(cart.delivery.zone === 'inside_dhaka' ? 'Inside Dhaka' : 'Outside Dhaka')}
                                        {cart.delivery.parcels.length > 1 && ` · ${t(':count parcels', { count: n(cart.delivery.parcels.length) })}`}
                                    </span>
                                )}
                            </dt>
                            <dd>{cart.delivery ? <Price amount={cart.delivery.total} /> : <span className='text-ink-muted'>{t('Choose an address')}</span>}</dd>
                        </div>
                        <SecuredDelivery delivery={cart.delivery} />
                        <CouponBox coupon={coupon} />
                        <div className='flex justify-between border-t border-paper-300 pt-3 text-base font-semibold'>
                            <dt>{t('Total')}</dt><dd><Price amount={cart.total} className='text-xl' /></dd>
                        </div>
                        {deposit > 0 && (
                            <>
                                <div className='flex justify-between text-sage-800'><dt>{t('Advance already paid')}</dt><dd>−<Price amount={deposit} /></dd></div>
                                <div className='flex justify-between font-semibold'><dt>{t('To pay now')}</dt><dd><Price amount={cart.total - deposit} /></dd></div>
                            </>
                        )}
                    </dl>
                    <Button type='submit' size='lg' block className='mt-6' loading={form.processing} disabled={!addressId || !cart.delivery}>
                        {payOnline ? <><FiLock aria-hidden /> {t('Place order and pay')}</> : <><FiCheck aria-hidden /> {t('Place order')}</>}
                    </Button>
                    <p className='mt-3 flex items-center justify-center gap-1 text-center text-xs text-ink-muted'>
                        <FiLock aria-hidden /> {t('Prices and charges are checked again when you place the order.')}
                    </p>
                    <p className='mt-2 flex items-center justify-center gap-1 text-center text-xs text-ink-muted'>
                        <FiTruck aria-hidden /> {t('Each artist packs and sends their own work.')}
                    </p>
                    <Link href='/cart' className='mt-4 block text-center text-sm text-sage-700 underline'>{t('Back to cart')}</Link>
                </aside>
            </form>
        </Container>
    );
}
