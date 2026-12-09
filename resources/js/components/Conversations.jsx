import { Link, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { FiEyeOff, FiMessageCircle, FiSend } from 'react-icons/fi';
import { inputClass } from './FormField';
import InputError from './InputError';
import Button from './ui/Button';
import Pagination from './ui/Pagination';
import { useT } from '../lib/i18n';
import { LOCAL_TZ } from '../lib/dealStatus';

function when(locale, value) {
    return new Date(value).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: LOCAL_TZ });
}

/** The list of conversations (step 3.9), for customers and for artists. */
export function ConversationList({ conversations, base, empty }) {
    const { t, locale } = useT();
    const items = conversations.data ?? [];
    if (items.length === 0) {
        return (
            <div className='rounded-md border border-dashed border-paper-400 p-10 text-center'>
                <FiMessageCircle aria-hidden className='mx-auto text-3xl text-ink-soft' />
                <p className='mt-3 text-ink-muted'>{empty}</p>
            </div>
        );
    }
    return (
        <>
            <ul className='divide-y divide-paper-200 rounded-md border border-paper-300 bg-white'>
                {items.map((c) => (
                    <li key={c.id}>
                        <Link href={`${base}/${c.id}`} className='flex items-start gap-3 p-4 hover:bg-paper-50'>
                            <span className={`mt-2 h-2 w-2 shrink-0 rounded-full ${c.unread ? 'bg-clay-600' : 'bg-transparent'}`} aria-hidden />
                            <span className='min-w-0 flex-1'>
                                <span className='flex justify-between gap-3'>
                                    <span className={`truncate ${c.unread ? 'font-semibold' : 'font-medium'}`}>{c.name}</span>
                                    <span className='shrink-0 text-xs text-ink-muted'>{when(locale, c.at)}</span>
                                </span>
                                {c.artwork && <span className='block truncate text-xs text-ink-muted'>{c.artwork}</span>}
                                <span className={`mt-1 block truncate text-sm ${c.unread ? 'text-ink' : 'text-ink-muted'}`}>{c.last}</span>
                                {c.unread && <span className='sr-only'>{t('Unread')}</span>}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
            <Pagination links={conversations.links} className='mt-6' />
        </>
    );
}

/** One conversation and the reply box. */
export function Thread({ conversation, messages, more, maxLength, postTo }) {
    const { t, locale } = useT();
    const form = useForm({ body: '' });
    const end = useRef(null);
    useEffect(() => { end.current?.scrollIntoView({ block: 'end' }); }, [messages.length]);
    const send = (e) => {
        e.preventDefault();
        form.post(postTo, { preserveScroll: true, onSuccess: () => form.reset('body') });
    };

    return (
        <div>
            {conversation.artwork && (
                <div className='mb-4 flex items-center gap-3 rounded-md bg-paper-100 p-3 text-sm'>
                    {conversation.artwork.image_url && <img src={conversation.artwork.image_url} alt='' className='h-12 w-10 rounded object-cover' />}
                    <span className='min-w-0'>
                        <span className='block text-xs text-ink-muted'>{t('About this artwork')}</span>
                        {conversation.artwork.url ? <Link href={conversation.artwork.url} className='font-medium underline-offset-2 hover:underline'>{conversation.artwork.title}</Link> : <span className='font-medium'>{conversation.artwork.title}</span>}
                    </span>
                </div>
            )}
            {more && <p className='mb-3 text-center text-xs text-ink-muted'>{t('Showing the latest messages.')}</p>}
            <ol className='space-y-3' aria-label={t('Messages')}>
                {messages.map((m) => (
                    <li key={m.id} className={`flex ${m.mine ? 'justify-end' : 'justify-start'}`}>
                        <div className={`max-w-[85%] rounded-lg px-3 py-2 text-sm ${m.mine ? 'bg-sage-600 text-white' : 'border border-paper-300 bg-white'}`}>
                            <p className='whitespace-pre-line break-words'>{m.body}</p>
                            <p className={`mt-1 text-[0.7rem] ${m.mine ? 'text-white/80' : 'text-ink-muted'}`}>{when(locale, m.at)}</p>
                            {m.hidden && (
                                <p className='mt-1 flex items-center gap-1 text-[0.7rem] text-white/90'>
                                    <FiEyeOff aria-hidden /> {t('Contact details were hidden from the other side.')}
                                </p>
                            )}
                        </div>
                    </li>
                ))}
            </ol>
            <div ref={end} />
            <form onSubmit={send} className='mt-5 rounded-md border border-paper-300 bg-white p-3'>
                <label htmlFor='reply' className='sr-only'>{t('Your message')}</label>
                <textarea id='reply' rows={3} maxLength={maxLength} required className={inputClass} value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)} placeholder={t('Write a message…')} />
                <InputError message={form.errors.body} />
                <div className='mt-2 flex flex-wrap items-center justify-between gap-2'>
                    <p className='text-xs text-ink-muted'>{t('Phone numbers, emails and links are hidden. Deal and pay only on Borno Bilash.')}</p>
                    <Button type='submit' size='sm' loading={form.processing}><FiSend aria-hidden /> {t('Send')}</Button>
                </div>
            </form>
        </div>
    );
}
