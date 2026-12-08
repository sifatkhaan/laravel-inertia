import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
import { Rate } from 'antd'
import { FaBehance, FaFacebookF, FaInstagram, FaYoutube } from 'react-icons/fa'
import { FiGlobe, FiHeart, FiMapPin } from 'react-icons/fi'
import ArtworkCard from '../../components/ArtworkCard'
import Button from '../../components/ui/Button'
import Container from '../../components/ui/Container'
import Pagination from '../../components/ui/Pagination'
import { useT } from '../../lib/i18n'

const NETWORKS = {
  facebook: [FaFacebookF, 'Facebook'],
  instagram: [FaInstagram, 'Instagram'],
  youtube: [FaYoutube, 'YouTube'],
  behance: [FaBehance, 'Behance'],
}

// Links the artist added: opened in a new tab, with no referrer and no ranking credit.
const outside = { target: '_blank', rel: 'noopener noreferrer nofollow ugc' }

export default function ArtistShow({ artist, artworks, following, isOwn, auth }) {
  const { t, n } = useT()
  const [busy, setBusy] = useState(false)
  const [storyOpen, setStoryOpen] = useState(false)
  const items = artworks.data ?? []
  const links = Object.entries(artist.social_links ?? {}).filter(([key]) => NETWORKS[key])

  const toggleFollow = () => {
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) }
    following
      ? router.delete(`/artists/${artist.slug}/follow`, options)
      : router.post(`/artists/${artist.slug}/follow`, {}, options)
  }

  const followButton = isOwn ? (
    <Button href='/artist' variant='outline'>{t('Open my dashboard')}</Button>
  ) : !auth?.user ? (
    <Button href='/login' variant='secondary'><FiHeart aria-hidden /> {t('Follow')}</Button>
  ) : (
    <Button onClick={toggleFollow} loading={busy} disabled={busy} variant={following ? 'outline' : 'secondary'} aria-pressed={following}>
      <FiHeart aria-hidden className={following ? 'fill-current text-clay-600' : ''} /> {following ? t('Following') : t('Follow')}
    </Button>
  )

  const description = (artist.bio ?? '').slice(0, 160)
  const hasAbout = Boolean(artist.bio || artist.story || artist.website || links.length)

  return (
    <div>
      <Head title={artist.name}>
        <meta name='description' content={description} />
        <meta property='og:title' content={artist.name} />
        <meta property='og:description' content={description} />
        {artist.photo && <meta property='og:image' content={artist.photo} />}
      </Head>

      <div className='h-40 w-full overflow-hidden bg-gradient-to-br from-sage-100 via-paper-200 to-clay-100 sm:h-56 md:h-72'>
        {artist.cover && <img src={artist.cover} alt='' className='h-full w-full object-cover' />}
      </div>

      <Container>
        <div className='-mt-14 flex flex-col gap-5 sm:-mt-16 md:flex-row md:items-end md:justify-between'>
          <div className='flex flex-col gap-4 sm:flex-row sm:items-end'>
            {artist.photo
              ? <img src={artist.photo} alt={artist.name} className='h-28 w-28 shrink-0 rounded-full border-4 border-paper-50 object-cover shadow-soft sm:h-32 sm:w-32' />
              : <div className='flex h-28 w-28 shrink-0 items-center justify-center rounded-full border-4 border-paper-50 bg-sage-100 text-4xl font-semibold text-sage-800 sm:h-32 sm:w-32' aria-hidden>{artist.name?.[0]}</div>}
            <div className='min-w-0 pb-1'>
              <p className='eyebrow mb-1'>{t('Artist')}</p>
              <h1 className='text-3xl font-semibold md:text-4xl'>{artist.name}</h1>
              {artist.place && <p className='mt-1 flex items-center gap-1 text-ink-muted'><FiMapPin aria-hidden /> {artist.place}</p>}
            </div>
          </div>
          <div className='flex flex-wrap items-center gap-2'>{followButton}</div>
        </div>

        <dl className='mt-6 flex flex-wrap gap-x-8 gap-y-2 border-y border-paper-300 py-4 text-sm'>
          <div><dt className='inline text-ink-muted'>{t('Artworks')}: </dt><dd className='inline font-semibold'>{n(artist.artworks)}</dd></div>
          <div><dt className='inline text-ink-muted'>{t('Followers')}: </dt><dd className='inline font-semibold'>{n(artist.followers)}</dd></div>
          {artist.ratings > 0 && (
            <div className='flex items-center gap-2'>
              <dt className='sr-only'>{t('Rating')}</dt>
              <dd className='flex items-center gap-2'><Rate disabled allowHalf value={artist.rating} className='text-sm' /> <span className='text-ink-muted'>({n(artist.ratings)})</span></dd>
            </div>
          )}
        </dl>

        <div className={`mt-8 grid gap-10 ${hasAbout ? 'lg:grid-cols-[1fr_2fr]' : ''}`}>
          {hasAbout && <aside>
            <h2 className='text-xl font-semibold'>{t('About the artist')}</h2>
            {artist.bio && <p className='mt-3 whitespace-pre-line leading-relaxed'>{artist.bio}</p>}
            {artist.story && (
              <div className='mt-4'>
                <p className={`whitespace-pre-line leading-relaxed text-ink-muted ${storyOpen ? '' : 'line-clamp-4'}`}>{artist.story}</p>
                {artist.story.length > 240 && (
                  <button type='button' onClick={() => setStoryOpen(!storyOpen)} className='mt-2 text-sm font-medium text-sage-700 underline'>
                    {storyOpen ? t('Show less') : t('Read more')}
                  </button>
                )}
              </div>
            )}
            {(links.length > 0 || artist.website) && (
              <div className='mt-5 flex flex-wrap gap-2'>
                {links.map(([key, url]) => {
                  const [Icon, name] = NETWORKS[key]
                  return (
                    <a key={key} href={url} {...outside} aria-label={name} title={name}
                      className='flex h-10 w-10 items-center justify-center rounded-full border border-paper-300 text-ink-muted hover:border-sage-600 hover:text-sage-700'>
                      <Icon aria-hidden />
                    </a>
                  )
                })}
                {artist.website && (
                  <a href={artist.website} {...outside}
                    className='flex h-10 items-center gap-2 rounded-full border border-paper-300 px-4 text-sm text-ink-muted hover:border-sage-600 hover:text-sage-700'>
                    <FiGlobe aria-hidden /> {t('Website')}
                  </a>
                )}
              </div>
            )}
          </aside>}

          <section aria-labelledby='works'>
            <h2 id='works' className='text-xl font-semibold'>{t('Artworks by :name', { name: artist.name })}</h2>
            {items.length > 0 ? (
              <>
                <div className={`mt-5 grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 md:gap-x-6 ${hasAbout ? '' : 'lg:grid-cols-4'}`}>
                  {items.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
                </div>
                <Pagination links={artworks.meta?.links} className='mt-10' />
              </>
            ) : (
              <p className='mt-5 rounded-md border border-dashed border-paper-400 p-8 text-center text-ink-muted'>
                {t('No artworks on sale yet. Follow :name to hear when new work arrives.', { name: artist.name })}
              </p>
            )}
          </section>
        </div>
      </Container>
    </div>
  )
}
