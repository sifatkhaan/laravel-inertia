import { Head, Link } from '@inertiajs/react'
import { Card, Empty, Statistic, Table } from 'antd'
import { useT } from '../../../lib/i18n'

/** Artists' money and the platform's commission (step 4.1). */
export default function LedgerIndex({ platform, artists }) {
  const { t, taka } = useT()
  const columns = [
    { title: t('Artist'), dataIndex: 'name', render: (name, a) => <Link href={`/admin/ledger/${a.id}`} className='font-medium hover:underline'>{name}</Link> },
    { title: t('Total sales'), dataIndex: 'sales', align: 'right', render: (v) => taka(v), responsive: ['md'] },
    { title: t('Commission'), dataIndex: 'commission', align: 'right', render: (v) => taka(v), responsive: ['md'] },
    { title: t('Held for now'), dataIndex: 'held', align: 'right', render: (v) => taka(v) },
    { title: t('Can be withdrawn'), dataIndex: 'available', align: 'right', render: (v) => <strong>{taka(v)}</strong> },
  ]
  return (
    <div className='max-w-5xl'>
      <Head title={t('Artist ledger')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Artist ledger')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Each delivered artwork adds the sale and takes off our commission. Lines are never changed; a correction is a new line with a reason.')}</p>
      <div className='mb-5 grid grid-cols-2 gap-3 md:grid-cols-4'>
        <Card size='small'><Statistic title={t('Commission this month')} value={taka(platform.commission_month)} /></Card>
        <Card size='small'><Statistic title={t('Commission in total')} value={taka(platform.commission_total)} /></Card>
        <Card size='small'><Statistic title={t('Owed to artists')} value={taka(platform.owed)} /></Card>
        <Card size='small'><Statistic title={t('Of which held')} value={taka(platform.held)} /></Card>
      </div>
      {(artists.data ?? []).length === 0
        ? <Card><Empty description={t('No ledger entries yet. They appear once a parcel is delivered.')} /></Card>
        : <Table rowKey='id' size='small' columns={columns} dataSource={artists.data} pagination={false} scroll={{ x: true }} />}
      {artists.links?.length > 3 && (
        <div className='mt-4 flex flex-wrap gap-2'>
          {artists.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
        </div>
      )}
    </div>
  )
}
