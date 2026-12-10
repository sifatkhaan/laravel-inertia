import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FiCalendar, FiMessageCircle, FiTag } from 'react-icons/fi';
import { inputClass } from './FormField';
import InputError from './InputError';
import Button from './ui/Button';
import { useT } from '../lib/i18n';

/**
 * Under the buy box (step 3.9): message the artist, make a price offer, or ask to see the work in person,
 * all on the platform. Contact details typed in any of these are hidden from the other side.
 */
export default function DealBox({ item, deal, artist }) {
    const { t, taka, locale } = useT();
    const { auth } = usePage().props;
    const [open, setOpen] = useState(null);
    if (!deal?.can_message) {
        return null;
    }
    const toggle = (key) => setOpen(open === key ? null : key);
    const tabClass = (key) => `flex flex-1 items-center justify-center gap-2 rounded border px-3 py-2 text-sm ${open === key ? 'border-sage-600 bg-sage-50 text-sage-800' : 'border-paper-400 hover:border-sage-600'}`;

    if (!auth?.user) {
        return (
            <p className='mt-4 rounded-md bg-paper-100 p-4 text-sm'>
                <Link href='/login' className='font-semibold underline'>{t('Log in')}</Link> {t('to message :artist, make an offer or ask to see this work.', { artist })}
            </p>
        );
    }

    return (
        <div className='mt-4'>
            <div className='flex flex-wrap gap-2'>
                {deal.conversation_id
                    ? <Link href={`/messages/${deal.conversation_id}`} className={tabClass('x')}><FiMessageCircle aria-hidden /> {t('Messages')}</Link>
                    : <button type='button' className={tabClass('message')} onClick={() => toggle('message')} aria-expanded={open === 'message'}><FiMessageCircle aria-hidden /> {t('Message')}</button>}
                {deal.min_offer && !deal.offer && <button type='button' className={tabClass('offer')} onClick={() => toggle('offer')} aria-expanded={open === 'offer'}><FiTag aria-hidden /> {t('Make an offer')}</button>}
                {!deal.viewing && <button type='button' className={tabClass('viewing')} onClick={() => toggle('viewing')} aria-expanded={open === 'viewing'}><FiCalendar aria-hidden /> {t('See it in person')}</button>}
            </div>

            {deal.offer && (
                <p className='mt-3 rounded-md bg-sage-50 p-3 text-sm text-sage-900'>
                    {deal.offer.status === 'accepted'
                        ? <>{t('Your offer of :amount was accepted.', { amount: taka(deal.offer.amount) })} <Link href='/offers' className='font-semibold underline'>{t('Buy at this price')}</Link></>
                        : deal.offer.status === 'countered'
                        ? <>{t('The artist offers a final price of :amount.', { amount: taka(deal.offer.counter_amount) })} <Link href='/offers' className='font-semibold underline'>{t('Accept or decline')}</Link></>
                        : <>{t('You offered :amount. Waiting for the artist.', { amount: taka(deal.offer.amount) })} <Link href='/offers' className='underline'>{t('My offers')}</Link></>}
                </p>
            )}
            {deal.viewing && (
                <p className='mt-3 rounded-md bg-sage-50 p-3 text-sm text-sage-900'>
                    {deal.viewing === 'confirmed' ? t('Your viewing is confirmed.') : t('You asked to see this work. Waiting for the artist.')} <Link href='/viewings' className='underline'>{t('My viewings')}</Link>
                </p>
            )}

            {open === 'message' && <MessageForm item={item} artist={artist} />}
            {open === 'offer' && !deal.offer && <OfferForm item={item} min={deal.min_offer} />}
            {open === 'viewing' && !deal.viewing && <ViewingForm item={item} />}
            {open && !(open === 'offer' && deal.offer) && !(open === 'viewing' && deal.viewing) && <p className='mt-2 text-xs text-ink-muted'>{t('For your safety, phone numbers, emails and links are hidden. Pay only on Borno Bilash: your money is held until you have the work.')}</p>}
        </div>
    );
}

function MessageForm({ item, artist }) {
    const { t } = useT();
    const form = useForm({ artwork_id: item.id, body: '' });
    return (
        <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); form.post('/messages', { preserveScroll: true }); }}>
            <label className='block text-sm font-medium' htmlFor='deal-message'>{t('Your message to :artist', { artist })}</label>
            <textarea id='deal-message' rows={3} maxLength={2000} required className={inputClass} value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)} placeholder={t('Ask about the size, the frame, the colours…')} />
            <InputError message={form.errors.body || form.errors.artwork_id} />
            <Button type='submit' size='sm' loading={form.processing}>{t('Send')}</Button>
        </form>
    );
}

function OfferForm({ item, min }) {
    const { t, taka } = useT();
    const form = useForm({ variant_id: item.variant_id, amount: '', note: '' });
    return (
        <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); form.post('/offers', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
            <label className='block text-sm font-medium' htmlFor='deal-amount'>{t('Your price (৳)')}</label>
            <input id='deal-amount' type='number' inputMode='numeric' min={min} max={Math.ceil(item.price) - 1} step='1' required className={inputClass}
                value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
            <p className='text-xs text-ink-muted'>{t('From :min to just under :price. The artist has two days to answer; if they accept, you have two days to buy.', { min: taka(min), price: taka(item.price) })}</p>
            <InputError message={form.errors.amount} />
            <input type='text' maxLength={300} className={inputClass} placeholder={t('A note for the artist (optional)')} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            <Button type='submit' size='sm' loading={form.processing}>{t('Send offer')}</Button>
        </form>
    );
}

function ViewingForm({ item }) {
    const { t } = useT();
    const form = useForm({ artwork_id: item.id, preferred_at: '', note: '' });
    return (
        <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); form.post('/viewings', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
            <label className='block text-sm font-medium' htmlFor='deal-when'>{t('When would you like to come? (Bangladesh time)')}</label>
            <input id='deal-when' type='datetime-local' required className={inputClass} value={form.data.preferred_at} onChange={(e) => form.setData('preferred_at', e.target.value)} />
            <InputError message={form.errors.preferred_at} />
            <input type='text' maxLength={500} className={inputClass} placeholder={t('A note (optional): which days suit you')} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            <p className='text-xs text-ink-muted'>{t('The artist confirms a time and a place (their studio or a gallery). If you like it, buy it here.')}</p>
            <Button type='submit' size='sm' loading={form.processing}>{t('Ask to see it')}</Button>
        </form>
    );
}
