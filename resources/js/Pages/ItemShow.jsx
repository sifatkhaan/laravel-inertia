import { Head, Link, router } from '@inertiajs/react';
import { Rate } from 'antd';
import { useState } from 'react'
import { FiPhone } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import ModelViewer from '../components/ModelViewer';
import SpinViewer from '../components/SpinViewer';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import { useT } from '../lib/i18n';

// Database values -> English labels (translated with t()).
const SURFACES = { paper: 'Paper', canvas: 'Canvas', board: 'Board', wood: 'Wood', metal: 'Metal', other: 'Other' };
const SHAPES = { portrait: 'Portrait', landscape: 'Landscape', square: 'Square' };
const UNITS = { inch: 'inch', cm: 'cm' };

function Availability({ stock }) {
    const { t, n } = useT();
    if (stock == null) return <Badge>{t('Not for sale')}</Badge>;
    if (stock <= 0) return <Badge tone="danger">{t('Sold out')}</Badge>;
    if (stock <= 2) return <Badge tone="warning">{t('Only :count left', { count: n(stock) })}</Badge>;
    return <Badge tone="success">{t('In stock')}</Badge>;
}

const VIDEO_TITLES = { artwork: 'Video of the artwork', making: 'Making-of video', packaging: 'Packaging video' }

export default function ItemShow({ item }) {
    const { t, n } = useT();
    const [tab, setTab] = useState('description');
    const gallery = item?.gallery ?? [];
    const [activeImage, setActiveImage] = useState(0);
    const mainImage = gallery[activeImage]?.large ?? gallery[activeImage]?.medium ?? item?.image_url;
    const canBuy = item?.stock > 0;
    const artist = item?.artist?.display_name;

    const size = item?.width && item?.height
        ? `${[item.width, item.height, item.depth].filter(Boolean).map((v) => n(Number(v))).join(' × ')} ${t(UNITS[item.unit] ?? item.unit)}`
        : null;

    const details = [
        [t('Artist'), artist],
        [t('Category'), item?.category?.name],
        [t('Medium'), item?.materials?.join(', ')],
        [t('Surface'), SURFACES[item?.surface] && t(SURFACES[item.surface])],
        [t('Size'), size],
        [t('Shape'), SHAPES[item?.orientation] && t(SHAPES[item.orientation])],
    ].filter(([, value]) => value);

    const views = [
        ['photo', t('Photos')],
        ...(item?.spin?.length ? [['spin', t('360° view')]] : []),
        ...(item?.model_url ? [['model', t('3D')]] : []),
    ];
    const [view, setView] = useState('photo');

    const tabs = [['description', t('Description')], ['artist', t('About the artist')], ['video', item?.videos?.length > 1 ? t('Videos') : t('Video')]];

    return (
        <Container className='py-8 md:py-14'>
            <Head title={item.title} />
            <div className='grid gap-10 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-16'>
                {/* Image and gallery */}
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
                    <div className='flex items-center justify-center rounded-md bg-paper-200 p-4 md:p-10'>
                        {view === 'spin' ? (
                            <SpinViewer frames={item.spin} alt={item.title} />
                        ) : view === 'model' ? (
                            <ModelViewer src={item.model_url} poster={item.image_url} alt={item.title} />
                        ) : (
                            <ArtImage src={mainImage} alt={artist ? t(':title by :artist', { title: item.title, artist }) : item.title}
                                className='max-h-[75vh] w-auto max-w-full object-contain shadow-lift' />
                        )}
                    </div>
                    {view === 'photo' && gallery.length > 1 && (
                        <div className='mt-3 flex flex-wrap gap-2'>
                            {gallery.map((image, index) => (
                                <button key={index} type="button" onClick={() => setActiveImage(index)}
                                    aria-label={t('Show image :number', { number: n(index + 1) })} aria-pressed={index === activeImage}
                                    className={`h-16 w-16 overflow-hidden rounded-sm border-2 ${index === activeImage ? 'border-sage-600' : 'border-transparent opacity-70 hover:opacity-100'}`}>
                                    <ArtImage src={image.thumb} alt="" className="h-full w-full object-cover" />
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                {/* Buy box */}
                <div className='lg:sticky lg:top-28 lg:self-start'>
                    {item?.category?.name && <p className='eyebrow mb-3'>{item.category.name}</p>}
                    <h1 className='text-4xl font-semibold leading-tight md:text-5xl'>{item?.title}</h1>
                    {artist && (
                        <p className='mt-2 text-lg text-ink-muted'>
                            {item.artist?.url
                                ? <Link href={item.artist.url} className='hover:text-sage-700 hover:underline'>{t('by :artist', { artist })}</Link>
                                : t('by :artist', { artist })}
                        </p>
                    )}

                    <div className='mt-6 flex items-center gap-4'>
                        <Price amount={item?.price} className='text-3xl' />
                        <Availability stock={item?.stock} />
                    </div>

                    <Button size="lg" block className='mt-6' disabled={!canBuy}
                        onClick={() => router.get(`/sell-item/${item.id}`)}>
                        {canBuy ? t('Buy now') : t('Sold out')}
                    </Button>

                    <dl className='mt-8 divide-y divide-paper-300 border-y border-paper-300 text-sm'>
                        {details.map(([label, value]) => (
                            <div key={label} className='flex justify-between gap-4 py-3'>
                                <dt className='text-ink-muted'>{label}</dt>
                                <dd className='text-right font-medium'>{value}</dd>
                            </div>
                        ))}
                    </dl>

                    {item?.artist?.rating_avg > 0 && (
                        <div className='mt-4 flex items-center gap-2 text-sm text-ink-muted'>
                            <Rate disabled allowHalf value={item.artist.rating_avg} className='text-sm' /> {t('Artist rating')}
                        </div>
                    )}

                    <p className='mt-6 flex items-center gap-2 text-sm text-ink-muted'>
                        <FiPhone aria-hidden /> {t('Questions? Call us on')} <a href="tel:+8801515249342" className='link'>+880 1515-249342</a>
                    </p>
                </div>
            </div>

            {/* Tabs */}
            <div className='mt-16 max-w-3xl'>
                <div role="tablist" className='flex gap-8 border-b border-paper-300'>
                    {tabs.map(([key, label]) => (
                        <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                            className={`-mb-px border-b-2 pb-3 text-sm font-medium ${tab === key ? 'border-ink text-ink' : 'border-transparent text-ink-muted hover:text-ink'}`}>
                            {label}
                        </button>
                    ))}
                </div>

                <div role="tabpanel" className='py-8'>
                    {tab === 'artist' ? (
                        item?.artist ? (
                            <div className='flex items-start gap-5'>
                                {item.artist.image_url && (
                                    <img src={item.artist.image_url} alt="" className="h-24 w-24 rounded-full object-cover" />
                                )}
                                <div>
                                    <p className='font-display text-2xl font-semibold'>{item.artist.display_name}</p>
                                    {item.artist.district && <p className='text-sm text-ink-muted'>{item.artist.district}</p>}
                                    {item.artist.bio && <p className='mt-3 leading-relaxed'>{item.artist.bio}</p>}
                                    {item.artist.url && (
                                        <Link href={item.artist.url} className='mt-4 inline-block font-medium text-sage-700 underline'>{t('See all work by :artist', { artist })}</Link>
                                    )}
                                </div>
                            </div>
                        ) : (
                            <p className='text-ink-muted'>{t('No artist information available.')}</p>
                        )
                    ) : tab === 'video' ? (
                        item?.videos?.length ? (
                            <div className='space-y-8'>
                                {item.videos.map((video) => (
                                    <figure key={video.kind}>
                                        {item.videos.length > 1 && <figcaption className='mb-2 font-semibold'>{t(VIDEO_TITLES[video.kind])}</figcaption>}
                                        <video controls preload="none" poster={video.poster ?? undefined} playsInline
                                            controlsList="nodownload noremoteplayback" disablePictureInPicture onContextMenu={(e) => e.preventDefault()}
                                            className="max-h-[75vh] w-full rounded-md bg-ink-900">
                                            <source src={video.url} type="video/mp4" />
                                        </video>
                                    </figure>
                                ))}
                            </div>
                        ) : (
                            <p className='text-ink-muted'>{t('No video for this artwork yet.')}</p>
                        )
                    ) : (
                        <p className='whitespace-pre-line text-lg leading-relaxed'>{item?.description}</p>
                    )}
                </div>
            </div>
        </Container>
    )
}
