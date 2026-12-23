import { Head, Link, router } from '@inertiajs/react'
import { FiEdit2, FiImage, FiPlus, FiTrash2 } from 'react-icons/fi'
import Badge from '../../../components/ui/Badge'
import Button from '../../../components/ui/Button'
import Pagination from '../../../components/ui/Pagination'
import { useT } from '../../../lib/i18n'
import { STATUS } from './status'

const TABS = [
  ['all', 'All'],
  ['draft', 'Drafts'],
  ['review', 'In review'],
  ['live', 'On sale'],
  ['other', 'Hidden or not accepted'],
]

export default function ArtworksIndex({ artworks, tab, counts }) {
  const { t, n, taka, date } = useT()
  const items = artworks.data ?? []

  const remove = (artwork) => {
    if (window.confirm(t('Delete ":title"? Its photos are deleted too. This cannot be undone.', { title: artwork.title }))) {
      router.delete(`/artist/artworks/${artwork.id}`, { preserveScroll: true })
    }
  }

  return (
    <div>
      <Head title={t('My artworks')} />
      <div className='mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between'>
        <div>
          <h1 className='text-2xl font-semibold sm:text-3xl'>{t('My artworks')}</h1>
          <p className='text-sm text-ink-muted'>{t('Add your work, send it for review and follow where each piece is.')}</p>
        </div>
        <Button href='/artist/artworks/create'><FiPlus aria-hidden /> {t('Add artwork')}</Button>
      </div>

      <nav aria-label={t('Filter by status')} className='-mx-1 mb-5 flex gap-1 overflow-x-auto pb-1'>
        {TABS.map(([key, label]) => (
          <Link key={key} href={`/artist/artworks${key === 'all' ? '' : `?tab=${key}`}`} preserveScroll
            aria-current={tab === key ? 'page' : undefined}
            className={`shrink-0 rounded-full px-3 py-1.5 text-sm ${tab === key ? 'bg-ink text-white' : 'bg-paper-200 text-ink-muted hover:text-ink'}`}>
            {t(label)} <span className='opacity-70'>{n(counts[key] ?? 0)}</span>
          </Link>
        ))}
      </nav>

      {items.length === 0 ? (
        <div className='rounded-md border border-dashed border-paper-400 p-8 text-center'>
          <FiImage aria-hidden className='mx-auto text-3xl text-ink-soft' />
          <p className='mt-3 text-ink-muted'>{counts.all === 0 ? t('You have not added any artwork yet.') : t('Nothing here.')}</p>
          {counts.all === 0 && <Button href='/artist/artworks/create' className='mt-4'><FiPlus aria-hidden /> {t('Add your first artwork')}</Button>}
        </div>
      ) : (
        <ul className='divide-y divide-paper-200 rounded-md border border-paper-300 bg-white'>
          {items.map((artwork) => {
            const status = STATUS[artwork.status] ?? STATUS.draft
            return (
              <li key={artwork.id} className='flex gap-3 p-3 sm:gap-4 sm:p-4'>
                <Link href={`/artist/artworks/${artwork.id}/edit`} className='h-20 w-20 shrink-0 overflow-hidden rounded bg-paper-200 sm:h-24 sm:w-24'>
                  {artwork.image
                    ? <img src={artwork.image} alt='' className='h-full w-full object-cover' loading='lazy' />
                    : <span className='flex h-full w-full items-center justify-center text-2xl text-ink-soft'><FiImage aria-hidden /></span>}
                </Link>
                <div className='min-w-0 flex-1'>
                  <div className='flex flex-wrap items-center gap-2'>
                    <Link href={`/artist/artworks/${artwork.id}/edit`} className='truncate font-semibold text-ink hover:underline'>{artwork.title}</Link>
                    <Badge tone={status.tone}>{t(status.label)}</Badge>
                    {artwork.sold_elsewhere && <Badge tone='clay'>{t('Sold elsewhere')}</Badge>}
                  </div>
                  {artwork.price !== null && (
                    <p className='mt-1 text-sm'>
                      {taka(artwork.price)} <span className='text-ink-muted'>· {t('you get :amount', { amount: taka(artwork.earning) })}</span>
                    </p>
                  )}
                  <p className='mt-0.5 text-xs text-ink-muted'>
                    {t(':count photos', { count: n(artwork.images) })} · {t('Updated :date', { date: date(artwork.updated_at) })}
                  </p>
                  {artwork.reason && <p className='mt-1 line-clamp-2 text-sm text-clay-700'>{artwork.reason}</p>}
                </div>
                <div className='flex shrink-0 flex-col gap-1 sm:flex-row sm:items-start'>
                  <Link href={`/artist/artworks/${artwork.id}/edit`} aria-label={t('Open :title', { title: artwork.title })}
                    className='rounded p-2 text-lg text-ink-muted hover:bg-paper-100 hover:text-ink'><FiEdit2 aria-hidden /></Link>
                  {artwork.can_delete && (
                    <button type='button' onClick={() => remove(artwork)} aria-label={t('Delete :title', { title: artwork.title })}
                      className='rounded p-2 text-lg text-danger-text hover:bg-danger-bg'><FiTrash2 aria-hidden /></button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
      <Pagination links={artworks.links} className='mt-6' />
    </div>
  )
}
