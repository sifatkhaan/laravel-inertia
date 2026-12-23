import { useState } from 'react'
import { Head, router, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Empty, Statistic, Table } from 'antd'
import { FiDownload } from 'react-icons/fi'
import { useT } from '../../lib/i18n'

const pad = (n) => String(n).padStart(2, '0')
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`

function presets() {
  const now = new Date()
  const y = now.getFullYear(), m = now.getMonth()
  return [
    ['This month', ymd(new Date(y, m, 1)), ymd(now)],
    ['Last month', ymd(new Date(y, m - 1, 1)), ymd(new Date(y, m, 0))],
    ['Last 30 days', ymd(new Date(y, m, now.getDate() - 29)), ymd(now)],
    ['This year', ymd(new Date(y, 0, 1)), ymd(now)],
  ]
}

/** Money reports for a date range, with CSV downloads (step 5.4). */
export default function Reports({ from, to, maxDays, platform: p, artists }) {
  const { t, taka, n } = useT()
  const { errors } = usePage().props
  const [range, setRange] = useState({ from, to })
  const show = (r) => router.get('/admin/reports', r, { preserveScroll: true })
  const query = `from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`

  const columns = [
    { title: t('Artist'), dataIndex: 'name', render: (v) => <span className='font-medium'>{v}</span> },
    { title: t('Sales'), dataIndex: 'sales', align: 'right', render: (v) => taka(v) },
    { title: t('Commission'), dataIndex: 'commission', align: 'right', render: (v) => taka(v), responsive: ['md'] },
    { title: t('Refunds'), dataIndex: 'refunds', align: 'right', render: (v) => taka(v), responsive: ['md'] },
    { title: t('Adjustments'), dataIndex: 'adjustments', align: 'right', render: (v) => taka(v), responsive: ['lg'] },
    { title: t('Earned'), dataIndex: 'earned', align: 'right', render: (v) => <strong>{taka(v)}</strong> },
    { title: t('Paid out'), dataIndex: 'paid_out', align: 'right', render: (v) => taka(v), responsive: ['md'] },
  ]

  const stat = (title, value, note) => (
    <Card size='small'>
      <Statistic title={t(title)} value={value} />
      {note && <div className='mt-1 text-xs text-ink-muted'>{note}</div>}
    </Card>
  )

  return (
    <div className='max-w-5xl'>
      <Head title={t('Reports')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Reports')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Sales, commission and each artist’s earnings for the days you pick (Bangladesh time). Downloads ask for your password and are written to the security log.')}</p>

      <Card size='small' className='mb-5'>
        <form className='flex flex-wrap items-end gap-3' onSubmit={(e) => { e.preventDefault(); show(range) }}>
          <label className='text-sm'>
            <div className='mb-1 text-ink-muted'>{t('From')}</div>
            <input type='date' value={range.from} max={range.to} onChange={(e) => setRange({ ...range, from: e.target.value })} className='rounded border border-paper-300 px-2 py-1' />
          </label>
          <label className='text-sm'>
            <div className='mb-1 text-ink-muted'>{t('To')}</div>
            <input type='date' value={range.to} min={range.from} onChange={(e) => setRange({ ...range, to: e.target.value })} className='rounded border border-paper-300 px-2 py-1' />
          </label>
          <Button type='primary' htmlType='submit'>{t('Show')}</Button>
          <div className='flex w-full flex-wrap gap-2'>
            {presets().map(([label, f, tt]) => (
              <Button key={label} size='small' onClick={() => { setRange({ from: f, to: tt }); show({ from: f, to: tt }) }}>{t(label)}</Button>
            ))}
          </div>
        </form>
        {(errors?.from || errors?.to) && <Alert className='mt-3' type='error' showIcon message={errors.from || errors.to} />}
        <div className='mt-2 text-xs text-ink-muted'>{t('Pick at most :days days at a time.', { days: n(maxDays) })}</div>
      </Card>

      <h2 className='mb-2 text-lg font-semibold'>{t('Our side')}</h2>
      <div className='mb-2 grid grid-cols-2 gap-3 md:grid-cols-4'>
        {stat('Orders placed', n(p.orders), p.orders_cancelled ? t(':count cancelled', { count: n(p.orders_cancelled) }) : null)}
        {stat('Value of orders', taka(p.orders_value), t('not counting cancelled ones'))}
        {stat('Money received for orders', taka(p.received_orders))}
        {stat('Artist registration fees', taka(p.registration_fees))}
        {stat('Custom artwork advances', taka(p.received_advances ?? 0), p.advance_commission ? t(':amount commission on kept advances', { amount: taka(p.advance_commission) }) : t('not yet used in an order'))}
        {stat('Artworks delivered', taka(p.sales_delivered), t(':count pieces', { count: n(p.items_delivered) }))}
        {stat('Commission earned', taka(p.commission), p.commission_back ? t(':amount given back on refunds', { amount: taka(p.commission_back) }) : null)}
        {stat('Coupon discounts', taka(p.discounts), t('paid by us, not the artist'))}
        {stat('Refunds paid', taka(p.refunds), t(':count refunds', { count: n(p.refunds_count) }))}
        {stat('Return courier cost', taka(p.return_courier ?? 0), t('paid by us when an artwork comes back'))}
        {stat('Sent to artists', taka(p.payouts), t(':count withdrawals', { count: n(p.payouts_count) }))}
      </div>
      <Card size='small' className='mb-6 border-sage-600'>
        <Statistic title={t('What we kept')} value={taka(p.net)} />
        <div className='mt-1 text-xs text-ink-muted'>{t('Commission earned (with commission on kept advances), less commission given back, plus registration fees, less coupon discounts and return courier costs. Delivery charges are not counted.')}</div>
      </Card>

      <div className='mb-2 flex flex-wrap items-center justify-between gap-2'>
        <h2 className='text-lg font-semibold'>{t('By artist')}</h2>
      </div>
      {artists.length === 0
        ? <Card className='mb-6'><Empty description={t('Nothing in these days.')} /></Card>
        : <Table className='mb-6' rowKey='id' size='small' columns={columns} dataSource={artists} pagination={{ pageSize: 25, hideOnSinglePage: true }} scroll={{ x: true }} />}

      <h2 className='mb-2 text-lg font-semibold'>{t('Download (CSV)')}</h2>
      <p className='mb-3 text-sm text-ink-muted'>{t('Opens in Excel or Google Sheets. The files have no customer names, phone numbers or addresses.')}</p>
      <div className='grid gap-2 sm:grid-cols-2'>
        {[
          ['sales', 'Delivered artworks', 'One line per artwork: price, commission, artist earning.'],
          ['artists', 'Earnings by artist', 'The table above.'],
          ['ledger', 'Artist ledger lines', 'Every money line for every artist.'],
          ['refunds', 'Refunds', 'Money sent back to customers, with the transaction ID.'],
        ].map(([kind, title, note]) => (
          <a key={kind} href={`/admin/reports/export/${kind}?${query}`} className='flex items-start gap-3 rounded border border-paper-300 p-3 hover:border-sage-600'>
            <FiDownload className='mt-1 shrink-0' />
            <span><span className='block font-medium'>{t(title)}</span><span className='block text-xs text-ink-muted'>{t(note)}</span></span>
          </a>
        ))}
      </div>
    </div>
  )
}
