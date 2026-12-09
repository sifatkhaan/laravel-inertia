import { Head, Link, router, usePage } from '@inertiajs/react'
import { Alert, Input, Pagination, Segmented, Table, Tag } from 'antd'
import { FiAlertTriangle, FiBox, FiFilm, FiImage, FiRotateCw } from 'react-icons/fi'
import { useT } from '../../../lib/i18n'

export const KIND_LABELS = { painting: 'Painting', sketch: 'Drawing or sketch', sculpture: 'Sculpture', photography: 'Photograph', digital: 'Digital art', craft: 'Craft' }

/** How long it has been waiting, in whole days (today counts as 0). */
function waitingDays(at) {
  return at ? Math.floor((Date.now() - new Date(at).getTime()) / 86400000) : null
}

export default function ReviewsIndex({ artworks, filters, counts }) {
  const { t, n, taka, date } = useT()
  const { flash } = usePage().props
  const go = (params) => router.get('/admin/reviews', { ...filters, ...params, page: undefined }, { preserveState: true, replace: true })
  const tab = (value, label) => ({ value, label: `${t(label)} (${n(Number(counts[value] ?? 0))})` })

  const columns = [
    {
      title: t('Artwork'), key: 'artwork',
      render: (_, a) => (
        <Link href={`/admin/reviews/${a.id}`} className='flex items-center gap-3'>
          <span className='h-14 w-14 shrink-0 overflow-hidden rounded bg-paper-200'>
            {a.image && <img src={a.image} alt='' className='h-full w-full object-cover' />}
          </span>
          <span className='min-w-0'>
            <span className='block font-medium text-ink'>{a.title}</span>
            <span className='block text-xs text-ink-muted'>{a.artist} · {t(KIND_LABELS[a.kind] ?? a.kind)}</span>
            {a.own && <Tag className='mt-1'>{t('Your own')}</Tag>}
          </span>
        </Link>
      ),
    },
    {
      title: t('Files'), key: 'files',
      render: (_, a) => (
        <span className='flex items-center gap-3 whitespace-nowrap text-ink-muted'>
          <span title={t('Photos')} className='inline-flex items-center gap-1'><FiImage aria-hidden />{n(a.counts.photos)}</span>
          {a.counts.videos > 0 && <span title={t('Videos')} className='inline-flex items-center gap-1'><FiFilm aria-hidden />{n(a.counts.videos)}</span>}
          {a.counts.spin > 0 && <span title={t('360° photos')} className='inline-flex items-center gap-1'><FiRotateCw aria-hidden />{n(a.counts.spin)}</span>}
          {a.counts.model && <span title={t('3D model')}><FiBox aria-hidden /></span>}
        </span>
      ),
    },
    {
      title: t('Copy check'), dataIndex: 'copy_warning',
      render: (warn) => warn
        ? <Tag color='red' icon={<FiAlertTriangle aria-hidden className='mr-1 inline' />}>{t('Looks like another artwork')}</Tag>
        : <span className='text-ink-muted'>—</span>,
    },
    { title: t('Price'), dataIndex: 'price', render: (price) => price !== null ? <span className='whitespace-nowrap'>{taka(price)}</span> : '—' },
    filters.tab === 'pending'
      ? {
          title: t('Waiting'), dataIndex: 'submitted_at',
          render: (at) => {
            const days = waitingDays(at)
            return at ? (
              <span className={`whitespace-nowrap ${days >= 2 ? 'font-medium text-danger-text' : ''}`}>
                {days === 0 ? t('Today') : t(':count days', { count: n(days) })}
              </span>
            ) : '—'
          },
        }
      : { title: t('Decided on'), dataIndex: 'reviewed_at', render: (at) => at ? <span className='whitespace-nowrap'>{date(at)}</span> : '—' },
  ]

  return (
    <div>
      <Head title={t('Artwork reviews')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Artwork reviews')}</h1>
        <p className='mt-1 text-ink-muted'>{t('Check what artists send before it goes on sale. Oldest first; we promise artists a reply within two working days.')}</p>
      </div>
      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}

      <div className='mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between'>
        <div className='max-w-full overflow-x-auto'>
          <Segmented value={filters.tab} onChange={(value) => go({ tab: value })}
            options={[tab('pending', 'Waiting for review'), tab('changes', 'Changes asked'), tab('rejected', 'Rejected'), tab('approved', 'Approved')]} />
        </div>
        <Input.Search allowClear className='w-full lg:w-72' defaultValue={filters.q} placeholder={t('Title or artist')} onSearch={(q) => go({ q })} />
      </div>

      <Table columns={columns} rowKey='id' dataSource={artworks.data} pagination={false} scroll={{ x: 'max-content' }}
        locale={{ emptyText: filters.tab === 'pending' ? t('Nothing waiting. Well done!') : t('No artworks here.') }} />
      {artworks.last_page > 1 && (
        <div className='mt-5 flex justify-end'>
          <Pagination current={artworks.current_page} total={artworks.total} pageSize={artworks.per_page} showSizeChanger={false}
            showLessItems onChange={(page) => router.get('/admin/reviews', { ...filters, page }, { preserveState: true })} />
        </div>
      )}
    </div>
  )
}
