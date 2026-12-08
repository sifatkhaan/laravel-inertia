import { Head, Link, usePage } from '@inertiajs/react'
import { FiArrowRight } from 'react-icons/fi';
import ArtImage from '../components/ArtImage';
import ArtworkCard from '../components/ArtworkCard';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Price from '../components/ui/Price';

const PROMISES = [
  ['Original work', 'Every piece comes straight from the artist who made it.'],
  ['Safe delivery', 'Packed with care and tracked to your door.'],
  ['Pay your way', 'bKash, Nagad, card or cash on delivery.'],
]

export default function Home({ hero, artworks = [] }) {
  const { categories = [] } = usePage().props

  return (
    <>
      <Head title="Original art from Bangladesh" />

      {/* Hero: the newest artwork, shown large. */}
      <section className='border-b border-paper-300 bg-paper-50'>
        <Container className='grid items-center gap-10 py-12 md:grid-cols-2 md:py-20'>
          <div>
            <p className='eyebrow mb-4'>Original art · Bangladesh</p>
            <h1 className='text-5xl font-semibold leading-[1.05] md:text-6xl'>
              Art that brings a room to life.
            </h1>
            <p className='mt-5 max-w-md text-lg text-ink-muted'>
              Paintings, sketches and crafts from artists across the country, each one an original.
            </p>
            <div className='mt-8 flex flex-wrap gap-3'>
              {categories[0] && <Button href={`/category/${categories[0].id}`} size="lg">Explore the collection</Button>}
              <Button href="/blog-list" variant="outline" size="lg">Read the journal</Button>
            </div>
          </div>
          {hero && (
            <Link href={`/items/${hero.id}`} className='group'>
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
      </section>

      {/* Collections */}
      {categories.length > 0 && (
        <Container as="section" className='py-14 md:py-20'>
          <div className='mb-8 flex items-end justify-between'>
            <div>
              <p className='eyebrow mb-2'>Browse</p>
              <h2 className='text-3xl font-semibold md:text-4xl'>Collections</h2>
            </div>
          </div>
          <div className='grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4'>
            {categories.map((category) => (
              <Link key={category.id} href={`/category/${category.id}`}
                className='group flex min-h-28 flex-col justify-between rounded-md border border-paper-300 bg-white p-5 shadow-soft transition hover:border-sage-400 hover:shadow-lift'>
                <span>
                  <span className='block font-display text-2xl font-semibold'>{category.name}</span>
                  {category.name_bn && <span className='font-bangla text-sm text-ink-muted'>{category.name_bn}</span>}
                </span>
                <span className='mt-4 flex items-center gap-1 text-sm text-sage-700'>
                  View <FiArrowRight className='transition group-hover:translate-x-1' aria-hidden />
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
            <p className='eyebrow mb-2'>Just in</p>
            <h2 className='text-3xl font-semibold md:text-4xl'>New arrivals</h2>
          </div>
          <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3 lg:grid-cols-4 md:gap-x-6'>
            {artworks.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
          </div>
        </Container>
      )}

      {/* Promises */}
      <section className='border-y border-paper-300 bg-sage-50'>
        <Container className='grid gap-8 py-12 md:grid-cols-3'>
          {PROMISES.map(([title, text]) => (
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
