import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Image, Rate } from 'antd';
import { useState } from 'react'
import { FiChevronLeft, FiChevronRight, FiHeart, FiPhone, FiTruck, FiZoomIn } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import ArtworkCard from '../components/ArtworkCard';
import ModelViewer from '../components/ModelViewer';
import SpinViewer from '../components/SpinViewer';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import SaveButton from '../components/SaveButton';
import DealBox from '../components/DealBox';
import { inputClass } from '../components/FormField';
import { useT } from '../lib/i18n'
import { collectionUrl } from '../lib/collections';

// Database values -> English labels (translated with t()).
const SURFACES = { paper: 'Paper', canvas: 'Canvas', board: 'Board', wood: 'Wood', metal: 'Metal', other: 'Other' };
const SHAPES = { portrait: 'Portrait', landscape: 'Landscape', square: 'Square' };
const KINDS = { painting: 'Painting', sketch: 'Drawing or sketch', sculpture: 'Sculpture', photography: 'Photograph', digital: 'Digital art', craft: 'Craft' };
const UNITS = { inch: 'inch', cm: 'cm' };
const VIDEO_TITLES = { artwork: 'Video of the artwork', making: 'Making-of video', packaging: 'Packaging video' }

function Availability({ stock }) {
    const { t, n } = useT();
    if (stock == null) return <Badge>{t('Not for sale')}</Badge>;
    if (stock <= 0) return <Badge tone="danger">{t('Sold out')}</Badge>;
    if (stock <= 2) return <Badge tone="warning">{t('Only :count left', { count: n(stock) })}</Badge>;
    return <Badge tone="success">{t('In stock')}</Badge>;
}

/** Photos with a zoom (the watermarked large copy), arrows, thumbnails; or the 360° view / 3D model. */
function Gallery({ item, alt }) {
    const { t, n } = useT();
    const gallery = item.gallery?.length ? item.gallery : [{ large: item.image_url, thumb: item.thumb_url }];
    const [active, setActive] = useState(0);
    const [zoom, setZoom] = useState(false);
    const [view, setView] = useState('photo');
    const views = [
        ['photo', t('Photos')],
        ...(item.spin?.length ? [['spin', t('360° view')]] : []),
        ...(item.model_url ? [['model', t('3D')]] : []),
    ];
    const image = gallery[active];
    const go = (step) => setActive((active + step + gallery.length) % gallery.length);
    const ready = gallery.filter((g) => g.large);

    return (
        <div>
            {views.length > 1 && (
                <div className='mb-3 flex flex-wrap gap-2' role='group' aria-label={t('How to look at it')}>
                    {views.map(([key, label]) => (
                        <button key={key} type='button' onClick={() => setView(key)} aria-pressed={view === key}
                            className={`rounded-full border px-4 py-1.5 text-sm font-medium ${view === key ? 'border-sage-600 bg-sage-600 text-white' : 'border-paper-300 bg-white text-ink hover:border-sage-400'}`}>
                            {label}
                        </button>
                    ))}
                </div>
            )}
            <div className='relative flex items-center justify-center rounded-md bg-paper-200 p-4 md:p-10'>
                {view === 'spin' ? (
                    <SpinViewer frames={item.spin} alt={alt} />
                ) : view === 'model' ? (
                    <ModelViewer src={item.model_url} poster={item.image_url} alt={alt} />
                ) : (
                    <>
                        <button type='button' onClick={() => image?.large && setZoom(true)} className='group relative flex w-full cursor-zoom-in justify-center'
                            aria-label={t('Zoom in on image :number', { number: n(active + 1) })}>
                            <ArtImage eager src={image?.large ?? image?.medium} alt={alt} className='max-h-[70vh] w-auto max-w-full object-contain shadow-lift' />
                            {image?.large && (
                                <span className='absolute bottom-2 right-2 rounded-full bg-white/90 p-2 text-ink shadow md:opacity-0 md:transition md:group-hover:opacity-100' aria-hidden>
                                    <FiZoomIn />
                                </span>
                            )}
                        </button>
                        {gallery.length > 1 && (
                            <>
                                <button type='button' onClick={() => go(-1)} aria-label={t('Previous image')}
                                    className='absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 text-xl text-ink shadow hover:bg-white'><FiChevronLeft /></button>
                                <button type='button' onClick={() => go(1)} aria-label={t('Next image')}
                                    className='absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 text-xl text-ink shadow hover:bg-white'><FiChevronRight /></button>
                                <span className='absolute bottom-2 left-2 rounded-full bg-white/90 px-2 py-0.5 text-xs text-ink'>{n(active + 1)} / {n(gallery.length)}</span>
                            </>
                        )}
                    </>
                )}
            </div>
            {view === 'photo' && gallery.length > 1 && (
                <div className='mt-3 flex gap-2 overflow-x-auto pb-1'>
                    {gallery.map((g, index) => (
                        <button key={index} type="button" onClick={() => setActive(index)}
                            aria-label={t('Show image :number', { number: n(index + 1) })} aria-pressed={index === active}
                            className={`h-16 w-16 shrink-0 overflow-hidden rounded-sm border-2 ${index === active ? 'border-sage-600' : 'border-transparent opacity-70 hover:opacity-100'}`}>
                            <ArtImage src={g.thumb} alt="" className="h-full w-full object-cover" />
                        </button>
                    ))}
                </div>
            )}
            {/* Zoom: only the watermarked 1600px copy, never the artist's file. */}
            {ready.length > 0 && (
                <div className='hidden'>
                    <Image.PreviewGroup items={ready.map((g) => g.large)}
                        preview={{
                            visible: zoom, current: Math.max(0, ready.indexOf(image)),
                            onVisibleChange: setZoom, onChange: (i) => setActive(gallery.indexOf(ready[i])),
                            imageRender: (node) => <div onContextMenu={(e) => e.preventDefault()}>{node}</div>,
                        }} />
                </div>
            )}
        </div>
    );
}

function ArtistCard({ card }) {
    const { t, n } = useT();
    const { auth } = usePage().props;
    const [busy, setBusy] = useState(false);
    const toggle = () => {
        const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
        card.following ? router.delete(`/artists/${card.slug}/follow`, options) : router.post(`/artists/${card.slug}/follow`, {}, options);
    };
    const facts = [
        card.district,
        t(card.artworks === 1 ? ':count artwork' : ':count artworks', { count: n(card.artworks) }),
        t(':count followers', { count: n(card.followers) }),
    ].filter(Boolean);

    return (
        <section aria-labelledby='artist-card' className='rounded-md border border-paper-300 bg-white p-5 md:p-6'>
            <p className='eyebrow mb-3'>{t('The artist')}</p>
            <div className='flex items-start gap-4'>
                {card.photo
                    ? <img src={card.photo} alt="" className="h-16 w-16 shrink-0 rounded-full object-cover md:h-20 md:w-20" />
                    : <span className='flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-sage-100 font-display text-2xl text-sage-800' aria-hidden>{card.name?.[0]}</span>}
                <div className='min-w-0 flex-1'>
                    <Link id='artist-card' href={card.url} className='font-display text-2xl font-semibold hover:text-sage-700'>{card.name}</Link>
                    <p className='text-sm text-ink-muted'>{facts.join(' · ')}</p>
                    {card.rating > 0 && (
                        <p className='mt-1 flex items-center gap-2 text-sm text-ink-muted'>
                            <Rate disabled allowHalf value={card.rating} className='text-sm' /> {t('Artist rating')}
                        </p>
                    )}
                </div>
            </div>
            {card.bio && <p className='mt-4 line-clamp-4 leading-relaxed text-ink-700'>{card.bio}</p>}
            <div className='mt-5 flex flex-wrap gap-3'>
                {!card.is_self && (auth?.user ? (
                    <Button onClick={toggle} loading={busy} disabled={busy} variant={card.following ? 'outline' : 'secondary'} aria-pressed={card.following}>
                        <FiHeart aria-hidden className={card.following ? 'fill-current text-clay-600' : ''} /> {card.following ? t('Following') : t('Follow')}
                    </Button>
                ) : (
                    <Button href='/login' variant='secondary'><FiHeart aria-hidden /> {t('Follow')}</Button>
                ))}
                <Button href={card.url} variant='outline'>{t('See all work')}</Button>
            </div>
        </section>
    );
}

function Reviews({ item, reviews }) {
    const { t, n, date } = useT();
    return (
        <section className='mt-16 max-w-3xl' aria-labelledby='reviews'>
            <h2 id='reviews' className='text-2xl font-semibold md:text-3xl'>{t('Reviews')}</h2>
            {item.rating_count > 0 && (
                <p className='mt-2 flex items-center gap-2 text-ink-muted'>
                    <Rate disabled allowHalf value={Number(item.rating_avg)} /> {t(':rating out of 5 · :count reviews', { rating: n(Number(item.rating_avg)), count: n(item.rating_count) })}
                </p>
            )}
            {reviews.length ? (
                <ul className='mt-6 divide-y divide-paper-300'>
                    {reviews.map((r) => (
                        <li key={r.id} className='py-5'>
                            <div className='flex flex-wrap items-center gap-x-3 gap-y-1'>
                                <Rate disabled value={r.rating} className='text-sm' />
                                <span className='font-medium'>{r.name}</span>
                                {r.verified && <Badge tone="success">{t('Bought it')}</Badge>}
                                <span className='text-sm text-ink-muted'>{date(r.at)}</span>
                            </div>
                            {r.title && <p className='mt-2 font-semibold'>{r.title}</p>}
                            {r.body && <p className='mt-1 whitespace-pre-line leading-relaxed'>{r.body}</p>}
                            {r.photos?.length > 0 && (
                                <div className='mt-3 flex flex-wrap gap-2'>
                                    <Image.PreviewGroup>
                                        {r.photos.map((src, k) => <Image key={k} src={src} width={72} height={72} className='rounded object-cover' alt={t('Photo from the buyer')} />)}
                                    </Image.PreviewGroup>
                                </div>
                            )}
                            {r.reply && (
                                <div className='mt-3 rounded-md bg-paper-100 p-3 text-sm'>
                                    <p className='font-medium'>{t('The artist replied')}</p>
                                    <p className='mt-1 whitespace-pre-line'>{r.reply}</p>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className='mt-4 text-ink-muted'>{t('No reviews yet. Only people who bought and received this artwork can review it.')}</p>
            )}
        </section>
    );
}

/** Questions about this artwork (step 5.1): answered ones for everybody, and the visitor's own while waiting. */
function Questions({ item, questions }) {
    const { t, date } = useT();
    const { auth } = usePage().props;
    const form = useForm({ question: '' });
    if (!questions) return null;
    const { answered = [], mine = [], can_ask: canAsk } = questions;
    const submit = (e) => {
        e.preventDefault();
        form.post(`/artworks/${item.id}/questions`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <section className='mt-16 max-w-3xl' aria-labelledby='questions'>
            <h2 id='questions' className='text-2xl font-semibold md:text-3xl'>{t('Questions and answers')}</h2>
            {answered.length > 0 ? (
                <ul className='mt-6 divide-y divide-paper-300'>
                    {answered.map((q) => (
                        <li key={q.id} className='py-4'>
                            <p className='font-medium'><span className='text-ink-muted'>{t('Q:')}</span> {q.question}</p>
                            <p className='mt-1 whitespace-pre-line'><span className='font-medium text-sage-700'>{t('A:')}</span> {q.answer}</p>
                            <p className='mt-1 text-xs text-ink-muted'>{q.name} · {date(q.at)}</p>
                        </li>
                    ))}
                </ul>
            ) : <p className='mt-4 text-ink-muted'>{t('No questions yet.')}</p>}
            {mine.length > 0 && (
                <ul className='mt-4 space-y-2'>
                    {mine.map((q) => (
                        <li key={q.id} className='rounded-md bg-paper-100 p-3 text-sm'>
                            <p>{q.question}</p>
                            <p className='mt-1 text-xs text-ink-muted'>{t('Waiting for the artist. We will email you when it is answered.')}</p>
                        </li>
                    ))}
                </ul>
            )}
            {canAsk && (auth?.user ? (
                <form onSubmit={submit} className='mt-6 space-y-2'>
                    <label htmlFor='ask-question' className='block text-sm font-medium'>{t('Ask the artist about this artwork')}</label>
                    <textarea id='ask-question' rows={3} maxLength={500} required className={inputClass} value={form.data.question}
                        onChange={(e) => form.setData('question', e.target.value)} placeholder={t('For example: is it signed? Is the frame included?')} />
                    {form.errors.question && <p className='text-sm text-danger-text'>{form.errors.question}</p>}
                    <p className='text-xs text-ink-muted'>{t('The question and the answer are shown here for everyone, with your first name. Phone numbers and links are hidden.')}</p>
                    <Button type='submit' size='sm' loading={form.processing}>{t('Ask')}</Button>
                </form>
            ) : (
                <p className='mt-6 text-sm'><Link href='/login' className='font-semibold underline'>{t('Log in')}</Link> {t('to ask the artist a question.')}</p>
            ))}
        </section>
    );
}

function Row({ title, href, linkText, items }) {
    if (!items.length) return null;
    return (
        <section className='mt-16'>
            <div className='mb-6 flex items-end justify-between gap-4'>
                <h2 className='text-2xl font-semibold md:text-3xl'>{title}</h2>
                {href && <Link href={href} className='shrink-0 text-sm font-medium text-sage-700 underline'>{linkText}</Link>}
            </div>
            <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6'>
                {items.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
            </div>
        </section>
    );
}

/** The original and its prints (step 5.5): one button each, with price and copies left. */
function EditionPicker({ editions, value, onChange }) {
    const { t, n, taka } = useT();
    if (editions.length < 2) return null;
    return (
        <fieldset className='mt-5'>
            <legend className='mb-2 text-sm font-medium'>{t('Choose')}</legend>
            <div className='grid gap-2'>
                {editions.map((e) => {
                    const active = e.id === value;
                    return (
                        <button key={e.id} type='button' onClick={() => onChange(e.id)} aria-pressed={active}
                            className={`flex items-center justify-between gap-3 rounded-md border px-3 py-2 text-left text-sm ${active ? 'border-sage-600 bg-sage-50' : 'border-paper-300 hover:border-sage-600'}`}>
                            <span>
                                <span className='block font-medium'>{e.label}</span>
                                <span className='block text-xs text-ink-muted'>
                                    {e.type === 'original' ? t('One of a kind, painted by the artist')
                                        : e.edition_size ? t('Numbered edition of :size · :left left', { size: n(e.edition_size), left: n(e.stock) })
                                        : t('Open edition print')}
                                </span>
                            </span>
                            <span className='shrink-0 font-semibold tabular-nums'>{e.stock > 0 ? taka(e.price) : t('Sold out')}</span>
                        </button>
                    );
                })}
            </div>
        </fieldset>
    );
}

export default function ItemShow({ item: listed, artistCard, delivery, deal, editions = [], madeForYou = false, reviews = [], questions, moreByArtist = [], similar = [] }) {
    const { t, n, date } = useT();
    const [choiceId, setChoiceId] = useState(() => (editions.find((e) => e.stock > 0) ?? editions[0])?.id ?? null);
    const choice = editions.find((e) => e.id === choiceId);
    const item = choice ? { ...listed, variant_id: choice.id, price: choice.price, compare_at_price: choice.compare_at_price, stock: choice.stock } : listed;
    const isPrint = choice?.type === 'print';
    const [tab, setTab] = useState('description');
    const [adding, setAdding] = useState(false);
    const [added, setAdded] = useState(false);
    const { props: { auth } } = usePage();
    const ownWork = auth?.user && artistCard?.slug && auth.user.artist?.slug === artistCard.slug;
    const addToCart = (thenCheckout = false) => router.post('/cart/items', { variant_id: item.variant_id, quantity: 1 }, {
        preserveScroll: true, onStart: () => setAdding(true), onFinish: () => setAdding(false),
        onSuccess: (page) => {
            const ok = !page.props.errors?.cart && !page.props.errors?.quantity;
            setAdded(ok);
            if (ok && thenCheckout) router.visit('/checkout');
        },
    });
    const canBuy = item?.stock > 0;
    const artist = item?.artist?.display_name;
    const alt = artist ? t(':title by :artist', { title: item.title, artist }) : item.title;
    const card = { ...artistCard, bio: item?.artist?.bio };

    const size = item?.width && item?.height
        ? `${[item.width, item.height, item.depth].filter(Boolean).map((v) => n(Number(v))).join(' × ')} ${t(UNITS[item.unit] ?? item.unit)}`
        : null;
    const tagLinks = (tags, key) => tags?.length ? (
        <span className='flex flex-wrap justify-end gap-x-2'>
            {tags.map((tag) => <Link key={tag.slug} href={`/shop?${key}=${tag.slug}`} className='underline decoration-paper-400 hover:text-sage-700'>{tag.name}</Link>)}
        </span>
    ) : null;

    const details = [
        [t('Type'), KINDS[item?.kind] && t(KINDS[item.kind])],
        [t('Medium'), item?.materials?.join(', ')],
        [t('Made on'), SURFACES[item?.surface] && t(SURFACES[item.surface])],
        [t('Size'), size],
        [t('Shape'), SHAPES[item?.orientation] && t(SHAPES[item.orientation])],
        [t('Weight'), item?.weight_kg ? `${n(item.weight_kg)} ${t('kg')}` : null],
        [t('Year made'), item?.year_created ? n(item.year_created, { useGrouping: false }) : null],
        [t('Original or print'), item?.edition === 'print' ? t('Print') : t('Original')],
        [t('Framed'), item?.is_framed ? t('Yes') : t('No')],
        [t('Style'), tagLinks(item?.styles, 'style')],
        [t('Subject'), tagLinks(item?.subjects, 'subject')],
    ].filter(([, value]) => value);

    // Ready to send, then 2–5 days on the road.
    const ready = item?.ready_to_ship_days ?? 3;
    const day = (days) => new Date(Date.now() + days * 86400000).toISOString();
    const discount = item?.compare_at_price ? Math.round((1 - item.price / item.compare_at_price) * 100) : 0;

    const tabs = [
        ['description', t('Description')],
        ...(item?.story ? [['story', t('The story behind it')]] : []),
        ...(item?.videos?.length ? [['video', item.videos.length > 1 ? t('Videos') : t('Video')]] : []),
    ];
    const category = item?.category;
    const crumbs = [
        ['/shop', t('Shop')],
        ...(category?.parent ? [[collectionUrl(category.parent), category.parent.name]] : []),
        ...(category ? [[category.parent ? collectionUrl(category.parent, category) : collectionUrl(category), category.name]] : []),
    ];

    return (
        <Container className='py-8 md:py-12'>
            {/* Description, link preview and product data come from the server (App\Support\Seo). */}
            <Head title={item.title} />
            <nav aria-label={t('Breadcrumb')} className='mb-6 text-sm text-ink-muted'>
                <ol className='flex flex-wrap items-center gap-1'>
                    {crumbs.map(([href, label], i) => (
                        <li key={href} className='flex items-center gap-1'>
                            {i > 0 && <FiChevronRight aria-hidden className='text-paper-400' />}
                            <Link href={href} className='hover:text-ink hover:underline'>{label}</Link>
                        </li>
                    ))}
                </ol>
            </nav>

            <div className='grid gap-10 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-16'>
                <Gallery item={item} alt={alt} />

                {/* Buy box */}
                <div className='lg:sticky lg:top-28 lg:self-start'>
                    <h1 className='text-4xl font-semibold leading-tight md:text-5xl'>{item?.title}</h1>
                    {artist && (
                        <p className='mt-2 text-lg text-ink-muted'>
                            {artistCard?.url ? <Link href={artistCard.url} className='hover:text-sage-700 hover:underline'>{t('by :artist', { artist })}</Link> : t('by :artist', { artist })}
                        </p>
                    )}
                    {item?.rating_count > 0 && (
                        <a href='#reviews' className='mt-2 flex items-center gap-2 text-sm text-ink-muted hover:text-ink'>
                            <Rate disabled allowHalf value={Number(item.rating_avg)} className='text-sm' /> {t(':count reviews', { count: n(item.rating_count) })}
                        </a>
                    )}

                    <div className='mt-6 flex flex-wrap items-center gap-x-4 gap-y-2'>
                        <Price amount={item?.price} className='text-3xl' />
                        {item?.compare_at_price && (
                            <>
                                <s className='text-lg text-ink-muted'><span className='sr-only'>{t('Earlier price')} </span><Price amount={item.compare_at_price} className='font-normal' /></s>
                                {discount > 0 && <Badge tone="clay">{t(':percent% off', { percent: n(discount) })}</Badge>}
                            </>
                        )}
                        <Availability stock={item?.stock} />
                    </div>
                    {madeForYou && <p className='mt-3 rounded-md bg-sage-50 p-3 text-sm'>{t('Made for you on your request. Only you can see and buy it.')}</p>}
                    <EditionPicker editions={editions} value={choiceId} onChange={(id) => { setChoiceId(id); setAdded(false); }} />

                    {canBuy && !ownWork ? (
                        <div className='mt-6 space-y-3'>
                            <Button size="lg" block loading={adding} onClick={() => addToCart()}>{t('Add to cart')}</Button>
                            {added && (
                                <p role='status' className='flex items-center justify-center gap-2 text-sm text-success-text'>
                                    {t('Added to your cart.')} <Link href='/cart' className='font-semibold underline'>{t('View cart')}</Link>
                                </p>
                            )}
                            <div className='grid grid-cols-2 gap-3'>
                                <Button size="lg" variant='outline' onClick={() => (isPrint || madeForYou ? addToCart(true) : router.get(`/sell-item/${item.id}`))}>{t('Buy now')}</Button>
                                <SaveButton artworkId={item.id} />
                            </div>
                        </div>
                    ) : (
                        <div className='mt-6 space-y-3'>
                            <Button size="lg" block disabled>{ownWork ? t('This is your artwork') : canBuy ? t('Buy now') : t('Sold out')}</Button>
                            {!ownWork && <SaveButton artworkId={item.id} />}
                        </div>
                    )}

                    {!ownWork && !isPrint && !madeForYou && <DealBox item={item} deal={deal} artist={artist} />}

                    {canBuy && (
                        <div className='mt-4 flex gap-3 rounded-md bg-paper-100 p-4 text-sm'>
                            <FiTruck aria-hidden className='mt-0.5 shrink-0 text-lg text-sage-700' />
                            <div>
                                <p className='font-medium'>{t('Arrives about :from – :to', { from: date(day(ready + delivery[0])), to: date(day(ready + delivery[1])) })}</p>
                                <p className='text-ink-muted'>{t('The artist sends it within :count days; delivery anywhere in Bangladesh.', { count: n(ready) })}</p>
                            </div>
                        </div>
                    )}

                    <dl className='mt-8 divide-y divide-paper-300 border-y border-paper-300 text-sm'>
                        {details.map(([label, value]) => (
                            <div key={label} className='flex justify-between gap-4 py-3'>
                                <dt className='shrink-0 text-ink-muted'>{label}</dt>
                                <dd className='text-right font-medium'>{value}</dd>
                            </div>
                        ))}
                    </dl>

                    <p className='mt-6 flex flex-wrap items-center gap-2 text-sm text-ink-muted'>
                        <FiPhone aria-hidden /> {t('Questions? Call us on')} <a href="tel:+8801515249342" className='link'>+880 1515-249342</a>
                    </p>
                </div>
            </div>

            <div className='mt-16 grid gap-10 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-16'>
                {/* Description, story, videos */}
                <div className='min-w-0'>
                    {tabs.length > 1 ? (
                        <div role="tablist" className='flex gap-6 overflow-x-auto border-b border-paper-300'>
                            {tabs.map(([key, label]) => (
                                <button key={key} type="button" role="tab" id={`tab-${key}`} aria-controls='tab-panel' aria-selected={tab === key} onClick={() => setTab(key)}
                                    className={`-mb-px shrink-0 border-b-2 pb-3 text-sm font-medium ${tab === key ? 'border-ink text-ink' : 'border-transparent text-ink-muted hover:text-ink'}`}>
                                    {label}
                                </button>
                            ))}
                        </div>
                    ) : <h2 className='border-b border-paper-300 pb-3 text-sm font-medium'>{t('Description')}</h2>}

                    <div role={tabs.length > 1 ? 'tabpanel' : undefined} id='tab-panel' aria-labelledby={`tab-${tab}`} className='py-8'>
                        {tab === 'video' ? (
                            <div className='space-y-8'>
                                {item.videos.map((video) => (
                                    <figure key={video.kind}>
                                        <figcaption className='mb-2 font-semibold'>{t(VIDEO_TITLES[video.kind])}</figcaption>
                                        <video controls preload="none" poster={video.poster ?? undefined} playsInline
                                            controlsList="nodownload noremoteplayback" disablePictureInPicture onContextMenu={(e) => e.preventDefault()}
                                            className="max-h-[75vh] w-full rounded-md bg-ink-900">
                                            <source src={video.url} type="video/mp4" />
                                        </video>
                                    </figure>
                                ))}
                            </div>
                        ) : (
                            <p className='whitespace-pre-line text-lg leading-relaxed'>{tab === 'story' ? item.story : item?.description}</p>
                        )}
                    </div>
                </div>
                {artistCard && <div className='min-w-0'><ArtistCard card={card} /></div>}
            </div>

            <Reviews item={item} reviews={reviews} />
            <Questions item={item} questions={questions} />
            <section className='mt-12 max-w-3xl border-t border-paper-300 pt-6 text-sm text-ink-muted'>
                {item.copyright_notice && <p className='font-medium text-ink'>{item.copyright_notice}</p>}
                <p className='mt-1'>{t('Buying an artwork makes the piece yours, not the right to copy or print it. The copyright stays with the artist.')}</p>
                {item.edition === 'original' && <p className='mt-1'>{t('Originals come with a Certificate of Authenticity that anyone can check.')} <Link href='/certificates' className='underline'>{t('Check a certificate')}</Link></p>}
                <p className='mt-2'><Link href={`/art/${item.slug}/report`} className='underline'>{t('Is this your work? Report a copyright problem')}</Link></p>
            </section>
            <Row title={t('More by :artist', { artist })} href={artistCard?.url} linkText={t('See all work')} items={moreByArtist} />
            <Row title={t('You may also like')} href={category ? collectionUrl(category.parent ?? category) : '/shop'} linkText={t('See more')} items={similar} />
        </Container>
    )
}
