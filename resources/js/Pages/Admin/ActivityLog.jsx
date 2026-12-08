import { Head, Link, router } from '@inertiajs/react'
import { Pagination, Segmented, Table, Tag } from 'antd'
import { useT } from '../../lib/i18n'

// Database values -> English labels (translated with t()).
const EVENTS = {
  created: 'Created', updated: 'Updated', deleted: 'Deleted', restored: 'Restored',
  login: 'Signed in', logout: 'Signed out', 'login failed': 'Failed sign-in', 'password reset': 'Password reset',
  'role added': 'Role added', 'role removed': 'Role removed',
}
const EVENT_COLORS = { deleted: 'red', 'login failed': 'orange', 'role added': 'blue', 'role removed': 'blue', 'password reset': 'gold' }
const TYPES = { Artwork: 'Artwork', ArtworkVariant: 'Price and stock', ArtistProfile: 'Artist', User: 'User', Category: 'Category', Setting: 'Setting', Coupon: 'Coupon', ArtistRegistration: 'Registration fee' }
const FIELDS = {
  title: 'Title', title_bn: 'Title in Bangla', status: 'Status', category_id: 'Category', artist_profile_id: 'Artist',
  published_at: 'Published', deleted_at: 'Deleted', price: 'Price', stock: 'Stock', is_active: 'Active',
  display_name: 'Name', commission_rate: 'Commission %', is_featured: 'Featured', name: 'Name', name_bn: 'Name in Bangla',
  email: 'Email', phone: 'Mobile number', parent_id: 'Parent category', key: 'Setting', value: 'Value',
  code: 'Code', type: 'Type', fee: 'Fee', discount: 'Discount', amount_due: 'Amount due', coupon_id: 'Coupon', usage_limit: 'Usage limit',
  locked_at: 'Sent with application', ends_at: 'Ends', starts_at: 'Starts', user_id: 'Only for',
  ip: 'IP address', agent: 'Browser', login: 'Email or mobile number', roles: 'Roles',
}

export default function ActivityLog({ activities, log }) {
  const { t, n, locale } = useT()
  const when = (iso) => new Date(iso).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' })
  const label = (map, key) => map[key] ? t(map[key]) : key

  const columns = [
    { title: t('When'), dataIndex: 'at', width: 170, render: (at) => <span className='whitespace-nowrap text-ink-muted'>{when(at)}</span> },
    { title: t('Who'), dataIndex: 'causer', width: 160, render: (name) => name ?? <span className='text-ink-muted'>{t('System or visitor')}</span> },
    { title: t('What happened'), dataIndex: 'event', width: 150, render: (event) => <Tag color={EVENT_COLORS[event]}>{label(EVENTS, event)}</Tag> },
    {
      title: t('On'), dataIndex: 'subject', width: 200,
      render: (subject) => subject && (
        <div>
          <div className='text-xs text-ink-muted'>{label(TYPES, subject.type)}</div>
          {subject.url ? <Link href={subject.url} className='link'>{subject.name ?? `#${subject.id}`}</Link> : (subject.name ?? `#${subject.id}`)}
        </div>
      ),
    },
    {
      title: t('Details'), key: 'details',
      render: (_, row) => (
        <div className='space-y-1 text-sm'>
          {row.changes.map((change) => (
            <div key={change.field}>
              <span className='text-ink-muted'>{label(FIELDS, change.field)}: </span>
              {change.old !== null && <><del className='text-danger-text'>{change.old}</del> → </>}
              <span className='font-medium'>{change.new ?? '—'}</span>
            </div>
          ))}
          {Object.entries(row.details).map(([key, value]) => (
            <div key={key} className='text-xs text-ink-muted'>{label(FIELDS, key)}: {value ?? '—'}</div>
          ))}
        </div>
      ),
    },
  ]

  const filter = (value) => router.get('/admin/activity', value === 'all' ? {} : { log: value }, { preserveState: true, replace: true })

  return (
    <div>
      <Head title={t('Activity log')} />
      <div className='mb-6 flex flex-wrap items-end justify-between gap-4'>
        <div>
          <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Activity log')}</h1>
          <p className='mt-1 text-ink-muted'>{t('Who changed what, and when. Kept for one year.')}</p>
        </div>
        <Segmented
          value={log ?? 'all'}
          onChange={filter}
          options={[
            { value: 'all', label: t('Everything') },
            { value: 'changes', label: t('Changes') },
            { value: 'security', label: t('Sign-ins and roles') },
          ]}
        />
      </div>
      <Table
        columns={columns}
        rowKey="id"
        dataSource={activities.data}
        pagination={false}
        scroll={{ x: 900 }}
        locale={{ emptyText: t('Nothing recorded yet.') }}
      />
      <div className='mt-5 flex flex-wrap items-center justify-between gap-3 text-sm text-ink-muted'>
        <span>{t(':count entries', { count: n(activities.total) })}</span>
        <Pagination
          current={activities.current_page}
          total={activities.total}
          pageSize={activities.per_page}
          showSizeChanger={false}
          showLessItems
          onChange={(page) => router.get('/admin/activity', { ...(log ? { log } : {}), page }, { preserveState: true })}
        />
      </div>
    </div>
  )
}
