import { Head, router } from '@inertiajs/react';
import { Rate } from 'antd';
import { useState } from 'react'
import { FiPhone } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import Badge from '../components/ui/Badge';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';

const TABS = [['description', 'Description'], ['artist', 'About the artist'], ['video', 'Video']];

const capitalize = (text) => text ? text.charAt(0).toUpperCase() + text.slice(1) : null;

function sizeText(item) {
    if (!item?.width || !item?.height) return null;
    const parts = [item.width, item.height, item.depth].filter(Boolean).map(Number);
    return `${parts.join(' × ')} ${item.unit}`;
}

function Availability({ stock }) {
    if (stock == null) return <Badge>Not for sale</Badge>;
    if (stock <= 0) return <Badge tone="danger">Sold out</Badge>;
    if (stock <= 2) return <Badge tone="warning">Only {stock} left</Badge>;
    return <Badge tone="success">In stock</Badge>;
}

export default function ItemShow({ item }) {
    const [tab, setTab] = useState('description');
    const gallery = item?.gallery ?? [];
    const [activeImage, setActiveImage] = useState(0);
    const mainImage = gallery[activeImage]?.large ?? gallery[activeImage]?.medium ?? item?.image_url;
    const canBuy = item?.stock > 0;

    const details = [
        ['Artist', item?.artist?.display_name],
        ['Category', item?.category?.name],
        ['Medium', item?.materials?.join(', ')],
        ['Surface', capitalize(item?.surface)],
        ['Size', sizeText(item)],
        ['Shape', capitalize(item?.orientation)],
    ].filter(([, value]) => value);

    return (
        <Container className='py-8 md:py-14'>
            <Head title={item.title} />
            <div className='grid gap-10 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-16'>
                {/* Image and gallery */}
                <div>
                    <div className='flex items-center justify-center rounded-md bg-paper-200 p-4 md:p-10'>
                        <ArtImage src={mainImage} alt={[item.title, item.artist?.display_name].filter(Boolean).join(' by ')}
                            className='max-h-[75vh] w-auto max-w-full object-contain shadow-lift' />
                    </div>
                    {gallery.length > 1 && (
                        <div className='mt-3 flex flex-wrap gap-2'>
                            {gallery.map((image, index) => (
                                <button key={index} type="button" onClick={() => setActiveImage(index)}
                                    aria-label={`Show image ${index + 1}`} aria-pressed={index === activeImage}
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
                    {item?.artist?.display_name && (
                        <p className='mt-2 text-lg text-ink-muted'>by <span className='text-ink'>{item.artist.display_name}</span></p>
                    )}

                    <div className='mt-6 flex items-center gap-4'>
                        <Price amount={item?.price} className='text-3xl' />
                        <Availability stock={item?.stock} />
                    </div>

                    <Button size="lg" block className='mt-6' disabled={!canBuy}
                        onClick={() => router.get(`/sell-item/${item.id}`)}>
                        {canBuy ? 'Buy now' : 'Sold out'}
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
                            <Rate disabled allowHalf value={item.artist.rating_avg} className='text-sm' /> Artist rating
                        </div>
                    )}

                    <p className='mt-6 flex items-center gap-2 text-sm text-ink-muted'>
                        <FiPhone aria-hidden /> Questions? Call us on <a href="tel:+8801515249342" className='link'>+880 1515-249342</a>
                    </p>
                </div>
            </div>

            {/* Tabs */}
            <div className='mt-16 max-w-3xl'>
                <div role="tablist" className='flex gap-8 border-b border-paper-300'>
                    {TABS.map(([key, label]) => (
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
                                </div>
                            </div>
                        ) : (
                            <p className='text-ink-muted'>No artist information available.</p>
                        )
                    ) : tab === 'video' ? (
                        item?.video_url ? (
                            <video controls preload="metadata" className="w-full rounded-md bg-ink-900">
                                <source src={item.video_url} type="video/mp4" />
                                Your browser does not support the video tag.
                            </video>
                        ) : (
                            <p className='text-ink-muted'>No video for this artwork yet.</p>
                        )
                    ) : (
                        <p className='whitespace-pre-line text-lg leading-relaxed'>{item?.description}</p>
                    )}
                </div>
            </div>
        </Container>
    )
}
