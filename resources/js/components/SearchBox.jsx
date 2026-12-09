import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { FiArrowRight, FiClock, FiGrid, FiSearch, FiUser, FiX } from 'react-icons/fi';
import { useT } from '../lib/i18n';

const MIN = 2;
const DELAY = 150; // ms after the last key before asking the server
const RECENT_KEY = 'bb.recentSearches';
const RECENT_MAX = 6;
const cache = new Map(); // text -> results, for this page visit

const readRecent = () => {
    try {
        const list = JSON.parse(localStorage.getItem(RECENT_KEY) ?? '[]');
        return Array.isArray(list) ? list.filter((s) => typeof s === 'string').slice(0, RECENT_MAX) : [];
    } catch {
        return [];
    }
};
const saveRecent = (text) => {
    try {
        localStorage.setItem(RECENT_KEY, JSON.stringify([text, ...readRecent().filter((s) => s !== text)].slice(0, RECENT_MAX)));
    } catch { /* private mode: no history, that's fine */ }
};

/** The typed words in bold inside a suggestion (plain text only, never HTML). */
function Highlight({ text = '', query }) {
    const words = query.trim().split(/\s+/).filter(Boolean).map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (!words.length || !text) return text;
    const parts = text.split(new RegExp(`(${words.join('|')})`, 'gi'));
    return parts.map((part, i) => (i % 2 ? <strong key={i} className='font-semibold text-ink'>{part}</strong> : part));
}

/**
 * The shop search, always on screen. Suggestions (artworks, artists, collections) drop down while typing;
 * arrow keys move through them, Enter opens the chosen one or the full results page.
 */
export default function SearchBox({ className = '' }) {
    const { t, n, taka } = useT();
    const { url } = usePage();
    const id = useId();
    const box = useRef(null);
    const input = useRef(null);
    const urlQuery = () => new URLSearchParams(url.split('?')[1] ?? '').get('q') ?? '';

    const [text, setText] = useState(urlQuery);
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState(null);
    const [loading, setLoading] = useState(false);
    const [active, setActive] = useState(-1);
    const [recent, setRecent] = useState([]);
    const query = text.trim();

    // Follow the address bar (e.g. back button, or a chip removed on the shop page).
    useEffect(() => { setText(urlQuery()); setOpen(false); }, [url]);

    // Ask the server shortly after typing stops; drop answers to older texts.
    useEffect(() => {
        if (query.length < MIN) { setResults(null); setLoading(false); return; }
        const key = query.toLowerCase();
        if (cache.has(key)) { setResults(cache.get(key)); setLoading(false); return; }
        setLoading(true);
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/search/suggest?q=${encodeURIComponent(query)}`, { signal: controller.signal, headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : null))
                .then((data) => { if (data) { cache.set(key, data); setResults(data); } setLoading(false); })
                .catch(() => {});
        }, DELAY);
        return () => { clearTimeout(timer); controller.abort(); };
    }, [query]);

    // Close when clicking or tapping anywhere else.
    useEffect(() => {
        const away = (e) => box.current && !box.current.contains(e.target) && setOpen(false);
        document.addEventListener('pointerdown', away);
        return () => document.removeEventListener('pointerdown', away);
    }, []);

    // Every choice in the panel, in order, for the arrow keys.
    const options = useMemo(() => {
        if (query.length < MIN) return recent.map((s) => ({ kind: 'recent', text: s, url: `/shop?q=${encodeURIComponent(s)}` }));
        if (!results) return [];
        return [
            ...results.artworks.map((a) => ({ kind: 'artwork', ...a })),
            ...results.artists.map((a) => ({ kind: 'artist', ...a })),
            ...results.categories.map((c) => ({ kind: 'category', ...c })),
            { kind: 'all', url: `/shop?q=${encodeURIComponent(query)}` },
        ];
    }, [results, query, recent]);
    useEffect(() => setActive(-1), [options]);

    const go = (href, searched = query) => {
        if (searched) saveRecent(searched);
        setOpen(false);
        input.current?.blur();
        router.visit(href);
    };
    const submit = (e) => {
        e.preventDefault();
        if (active >= 0 && options[active]) return go(options[active].url, options[active].text ?? query);
        if (query) go(`/shop?q=${encodeURIComponent(query)}`);
        else input.current?.focus();
    };
    const onKeyDown = (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            setOpen(true);
            if (!options.length) return;
            const step = e.key === 'ArrowDown' ? 1 : -1;
            // -1 is the text field itself; past either end the highlight goes back there.
            setActive((i) => {
                const next = i + step;
                if (next >= options.length) return -1;
                return next < -1 ? options.length - 1 : next;
            });
        } else if (e.key === 'Escape') {
            if (open) setOpen(false); else { setText(''); }
        }
    };

    const showPanel = open && (query.length >= MIN || recent.length > 0);
    const listId = `${id}-list`;
    const optionId = (i) => `${id}-opt-${i}`;
    const row = (i, extra = '') => ({
        id: optionId(i), role: 'option', 'aria-selected': active === i,
        onMouseEnter: () => setActive(i),
        className: `flex items-center gap-3 px-4 py-2.5 text-left ${active === i ? 'bg-paper-100' : ''} ${extra}`,
    });
    const linkProps = (i, href, searched = query) => ({
        href, ...row(i),
        onClick: (e) => { e.preventDefault(); go(href, searched); },
    });

    let index = 0;
    const artworks = results?.artworks ?? [];
    const artists = results?.artists ?? [];
    const categories = results?.categories ?? [];
    const nothing = results && !artworks.length && !artists.length && !categories.length;

    return (
        <div ref={box} className={`relative ${className}`}>
            <form role='search' onSubmit={submit} action='/shop'
                className='flex h-11 items-center rounded-full border border-paper-400 bg-white pl-4 pr-1 transition-colors focus-within:border-sage-500 focus-within:shadow-[0_0_0_3px_rgba(95,122,97,0.12)]'>
                <label htmlFor={`${id}-input`} className='sr-only'>{t('Search artworks')}</label>
                <input
                    ref={input} id={`${id}-input`} name='q' type='search' value={text} maxLength={80} autoComplete='off' enterKeyHint='search'
                    role='combobox' aria-expanded={showPanel} aria-controls={listId} aria-autocomplete='list'
                    aria-activedescendant={active >= 0 ? optionId(active) : undefined}
                    placeholder={t('Search artworks, artists, mediums…')}
                    onChange={(e) => { setText(e.target.value); setOpen(true); }}
                    onFocus={() => { setRecent(readRecent()); setOpen(true); }}
                    onKeyDown={onKeyDown}
                    className='h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-ink placeholder:text-ink-muted/70 focus:outline-none focus:ring-0 focus-visible:ring-0 focus-visible:ring-offset-0 [&::-webkit-search-cancel-button]:hidden'
                />
                {text && (
                    <button type='button' onClick={() => { setText(''); input.current?.focus(); }} aria-label={t('Clear search')}
                        className='mr-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-ink-muted hover:bg-paper-200 hover:text-ink focus-visible:ring-offset-0'>
                        <FiX aria-hidden />
                    </button>
                )}
                <button type='submit' aria-label={t('Search')}
                    className='flex h-9 shrink-0 items-center justify-center gap-2 rounded-full bg-clay-600 px-3 text-white transition hover:bg-clay-700 focus-visible:ring-offset-0 sm:px-4'>
                    <FiSearch aria-hidden className='text-lg' /> <span className='hidden text-sm font-medium md:inline'>{t('Search')}</span>
                </button>
            </form>

            {showPanel && (
                <div className='absolute inset-x-0 top-full z-40 mt-2 max-h-[min(70vh,34rem)] overflow-y-auto overscroll-contain rounded-xl border border-paper-300 bg-white py-2 shadow-lift'>
                    <ul id={listId} role='listbox' aria-label={t('Suggestions')}>
                        {query.length < MIN ? (
                            <>
                                <li className='flex items-center justify-between px-4 pb-1 pt-1'>
                                    <span className='eyebrow'>{t('Recent searches')}</span>
                                    <button type='button' className='text-xs text-ink-muted underline hover:text-ink'
                                        onClick={() => { localStorage.removeItem(RECENT_KEY); setRecent([]); }}>{t('Clear')}</button>
                                </li>
                                {recent.map((s, i) => (
                                    <li key={s}>
                                        <a {...linkProps(i, `/shop?q=${encodeURIComponent(s)}`, s)}>
                                            <FiClock aria-hidden className='shrink-0 text-ink-muted' /> <span className='truncate'>{s}</span>
                                        </a>
                                    </li>
                                ))}
                            </>
                        ) : !results ? (
                            <li className='px-4 py-6 text-center text-sm text-ink-muted' aria-live='polite'>{t('Searching…')}</li>
                        ) : nothing ? (
                            <li className='px-4 py-6 text-center text-sm' aria-live='polite'>
                                <p>{t('Nothing found for “:q”.', { q: query })}</p>
                                <p className='mt-1 text-ink-muted'>{t('Try another word, or search in English or Bangla.')}</p>
                            </li>
                        ) : (
                            <>
                                {artworks.length > 0 && <li className='eyebrow px-4 pb-1 pt-1' role='presentation'>{t('Artworks')}</li>}
                                {artworks.map((a) => {
                                    const i = index++;
                                    return (
                                        <li key={a.url}>
                                            <a {...linkProps(i, a.url)}>
                                                <span className='h-14 w-11 shrink-0 overflow-hidden rounded bg-paper-200'>
                                                    {a.image && <img src={a.image} alt='' loading='lazy' className='h-full w-full object-cover' />}
                                                </span>
                                                <span className='min-w-0 flex-1'>
                                                    <span className='block truncate text-ink-muted'><Highlight text={a.title} query={query} /></span>
                                                    {a.artist && <span className='block truncate text-xs text-ink-muted'><Highlight text={a.artist} query={query} /></span>}
                                                </span>
                                                <span className='shrink-0 text-right text-sm font-semibold tabular-nums'>
                                                    {a.sold_out ? <span className='text-xs font-normal text-ink-muted'>{t('Sold out')}</span> : taka(a.price)}
                                                </span>
                                            </a>
                                        </li>
                                    );
                                })}
                                {artists.length > 0 && <li className='eyebrow mt-1 border-t border-paper-200 px-4 pb-1 pt-3' role='presentation'>{t('Artists')}</li>}
                                {artists.map((a) => {
                                    const i = index++;
                                    return (
                                        <li key={a.url}>
                                            <a {...linkProps(i, a.url)}>
                                                <span className='flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sage-100 text-sage-700'><FiUser aria-hidden /></span>
                                                <span className='min-w-0 flex-1 truncate text-ink-muted'><Highlight text={a.name} query={query} /></span>
                                                <span className='shrink-0 text-xs text-ink-muted'>{t(a.count === 1 ? ':count artwork' : ':count artworks', { count: n(a.count) })}</span>
                                            </a>
                                        </li>
                                    );
                                })}
                                {categories.length > 0 && <li className='eyebrow mt-1 border-t border-paper-200 px-4 pb-1 pt-3' role='presentation'>{t('Collections')}</li>}
                                {categories.map((c) => {
                                    const i = index++;
                                    return (
                                        <li key={c.url}>
                                            <a {...linkProps(i, c.url)}>
                                                <span className='flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-paper-200 text-ink-muted'><FiGrid aria-hidden /></span>
                                                <span className='min-w-0 flex-1 truncate text-ink-muted'>
                                                    <Highlight text={c.name} query={query} />{c.parent && <span className='text-xs'> · {c.parent}</span>}
                                                </span>
                                            </a>
                                        </li>
                                    );
                                })}
                                <li className='mt-1 border-t border-paper-200'>
                                    <Link {...linkProps(index, `/shop?q=${encodeURIComponent(query)}`)} className={`${row(index).className} justify-between pt-3 font-medium text-sage-700`}>
                                        <span className='truncate'>{t('See all results for “:q”', { q: query })}</span> <FiArrowRight aria-hidden className='shrink-0' />
                                    </Link>
                                </li>
                            </>
                        )}
                        {loading && results && <li className='sr-only' aria-live='polite'>{t('Searching…')}</li>}
                    </ul>
                </div>
            )}
        </div>
    );
}
