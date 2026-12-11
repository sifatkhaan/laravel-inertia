import { Head, Link, usePage } from '@inertiajs/react'
import { FiArrowRight } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import ArtworkCard from '../components/ArtworkCard';
import HomeBanners from '../components/HomeBanners';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';
import { useT } from '../lib/i18n';
import { collectionUrl } from '../lib/collections'

export default function Home({ hero, artworks = [], banners = [] }) {
  const { categories = [] } = usePage().props
  const { t } = useT()

  const promises = [
    [t('Original work'), t('Every piece comes straight from the artist who made it.')],
    [t('Safe delivery'), t('Packed with care and tracked to your door.')],
    [t('Pay your way'), t('bKash, Nagad, card or cash on delivery.')],
  ]

  return (
    <>
      <Head title={t('Original art from Bangladesh')} />

      {banners.length > 0 && <HomeBanners banners={banners} />}

      {/* Hero: the newest artwork, shown large (when the team has no banners). */}
      {banners.length === 0 && <section className='border-b border-paper-300 bg-paper-50'>
        <Container className='grid items-center gap-10 py-12 md:grid-cols-2 md:py-20'>
          <div>
            <p className='eyebrow mb-4'>{t('Original art · Bangladesh')}</p>
            <h1 className='text-5xl font-semibold leading-[1.1] md:text-6xl'>
              {t('Art that brings a room to life.')}
            </h1>
            <p className='mt-5 max-w-md text-lg text-ink-muted'>
              {t('Paintings, sketches and crafts from artists across the country, each one an original.')}
            </p>
            <div className='mt-8 flex flex-wrap gap-3'>
              {categories[0] && <Button href='/shop' size="lg">{t('Explore the collection')}</Button>}
              <Button href="/blog-list" variant="outline" size="lg">{t('Read the journal')}</Button>
            </div>
          </div>
          {hero && (
            <Link href={hero.url ?? `/items/${hero.id}`} className='group'>
              <div className='overflow-hidden rounded-md bg-paper-200 shadow-lift'>
                <ArtImage src={hero.image_url} alt={hero.title} className='max-h-[55vh] md:max-h-[70vh] w-full object-cover transition duration-400 group-hover:scale-[1.02]' />
              </div>
              <div className='mt-3 flex items-baseline justify-between gap-3 text-sm'>
                <span><span className='font-display text-lg font-semibold'>{hero.title}</span> <span className='text-ink-muted'>· {hero.artist?.display_name}</span></span>
                <Price amount={hero.price} className='text-lg' />
              </div>
            </Link>
          )}
        </Container>
      </section>}

      {/* Collections */}
      {categories.length > 0 && (
        <Container as="section" className='py-14 md:py-20'>
          <div className='mb-8'>
            <p className='eyebrow mb-2'>{t('Browse')}</p>
            <h2 className='text-3xl font-semibold md:text-4xl'>{t('Collections')}</h2>
          </div>
          <div className='grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4'>
            {categories.map((category) => (
              <Link key={category.id} href={collectionUrl(category)}
                className='group flex min-h-28 flex-col justify-between rounded-md border border-paper-300 bg-white p-5 shadow-soft transition hover:border-sage-400 hover:shadow-lift'>
                <span className='block font-display text-2xl font-semibold'>{category.name}</span>
                <span className='mt-4 flex items-center gap-1 text-sm text-sage-700'>
                  {t('View')} <FiArrowRight className='transition group-hover:translate-x-1' aria-hidden />
                </span>
              </Link>
            ))}
          </div>
        </Container>
      )}

      {/* New arrivals */}
      {artworks.length > 0 && (
        <Container as="section" className='pb-14 md:pb-20'>
          <div className='mb-8'>
            <p className='eyebrow mb-2'>{t('Just in')}</p>
            <h2 className='text-3xl font-semibold md:text-4xl'>{t('New arrivals')}</h2>
          </div>
          <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3 lg:grid-cols-4 md:gap-x-6'>
            {artworks.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
          </div>
        </Container>
      )}

      {/* Promises */}
      <section className='border-y border-paper-300 bg-sage-50'>
        <Container className='grid gap-8 py-12 md:grid-cols-3'>
          {promises.map(([title, text]) => (
            <div key={title}>
              <h3 className='text-2xl font-semibold'>{title}</h3>
              <p className='mt-2 text-ink-muted'>{text}</p>
            </div>
          ))}
        </Container>
      </section>
    </>
  )
}
