import { Head, Link, router } from '@inertiajs/react'
import { Avatar, Input, Pagination, Segmented, Table, Tag } from 'antd'
import { useT } from '../../../lib/i18n'

export const ARTIST_STATUS = {
  draft: ['Not sent yet', 'default'],
  pending_payment: ['Waiting for fee', 'gold'],
  pending_review: ['Waiting for review', 'blue'],
  approved: ['Approved', 'green'],
  rejected: ['Sent back', 'red'],
  suspended: ['Suspended', 'volcano'],
}

export const FEE_STATUS = { due: 'Due', paid: 'Paid', waived: 'Waived', discounted: 'Discounted', expired: 'Expired' }

export default function ArtistsIndex({ artists, filters, counts }) {
  const { t, n, taka, date } = useT()

  const go = (params) => router.get('/admin/artists', { ...filters, ...params, page: undefined }, { preserveState: true, replace: true })
  const total = Object.values(counts).reduce((sum, value) => sum + Number(value), 0)
  const tab = (value, label) => ({
    value,
    label: `${t(label)} (${n(value === 'all' ? total : Number(counts[value] ?? 0))})`,
  })

  const columns = [
    {
      title: t('Artist'), key: 'artist',
      render: (_, a) => (
        <Link href={`/admin/artists/${a.id}`} className='flex items-center gap-3'>
          <Avatar src={a.photo} size={40}>{a.name?.[0]}</Avatar>
          <span className='min-w-0'>
            <span className='block font-medium text-ink'>{a.name}</span>
            <span className='block text-xs text-ink-muted'>{a.email}</span>
          </span>
        </Link>
      ),
    },
    { title: t('District'), dataIndex: 'place' },
    { title: t('Status'), dataIndex: 'status', render: (s) => <Tag color={ARTIST_STATUS[s]?.[1]}>{t(ARTIST_STATUS[s]?.[0] ?? s)}</Tag> },
    { title: t('Sent on'), dataIndex: 'submitted_at', render: (at) => at ? <span className='whitespace-nowrap'>{date(at)}</span> : '—' },
    {
      title: t('Registration fee'), dataIndex: 'fee',
      render: (fee) => fee ? (
        <span className='whitespace-nowrap'>{t(FEE_STATUS[fee.status] ?? fee.status)}{fee.amount_due > 0 && ` · ${taka(fee.amount_due)}`}</span>
      ) : '—',
    },
    { title: t('Commission'), dataIndex: 'commission', render: (rate) => `${n(rate)}%` },
  ]

  return (
    <div>
      <Head title={t('Artists')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Artists')}</h1>
        <p className='mt-1 text-ink-muted'>{t('Review applications, and manage approved artists.')}</p>
      </div>

      <div className='mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between'>
        <div className='max-w-full overflow-x-auto'>
          <Segmented value={filters.status} onChange={(status) => go({ status })}
            options={[tab('pending_review', 'Waiting for review'), tab('approved', 'Approved'), tab('rejected', 'Sent back'),
              tab('suspended', 'Suspended'), tab('draft', 'Not sent yet'), tab('all', 'Everyone')]} />
        </div>
        <Input.Search allowClear className='w-full lg:w-72' defaultValue={filters.q} placeholder={t('Name or email')}
          onSearch={(q) => go({ q })} />
      </div>

      <Table columns={columns} rowKey='id' dataSource={artists.data} pagination={false} scroll={{ x: 'max-content' }}
        locale={{ emptyText: t('No artists here.') }} />
      {artists.last_page > 1 && (
        <div className='mt-5 flex justify-end'>
          <Pagination current={artists.current_page} total={artists.total} pageSize={artists.per_page} showSizeChanger={false}
            showLessItems onChange={(page) => router.get('/admin/artists', { ...filters, page }, { preserveState: true })} />
        </div>
      )}
    </div>
  )
}
