import { Head, Link, router } from '@inertiajs/react'
import { Input, Pagination, Segmented, Table, Tag } from 'antd'
import { useT } from '../../../lib/i18n'

export const ORDER_STATUS = {
  pending: ['New', 'blue'],
  processing: ['Going ahead', 'green'],
  completed: ['Completed', 'default'],
  cancelled: ['Cancelled', 'red'],
}

export const PAYMENT_STATUS = {
  unpaid: ['Not checked yet', 'gold'],
  cod_pending: ['Cash on delivery', 'cyan'],
  paid: ['Paid', 'green'],
  partially_refunded: ['Partly refunded', 'purple'],
  refunded: ['Refunded', 'purple'],
}

export const METHODS = { cod: 'Cash on delivery', manual_bkash: 'bKash', manual_nagad: 'Nagad', sslcommerz: 'Online payment' }

/** An online order that isn't paid has nothing for us to check: the customer still has to pay. */
export const paymentLabel = (o) => (o.payment_method === 'sslcommerz' && o.payment_status === 'unpaid' ? 'Not paid yet' : PAYMENT_STATUS[o.payment_status]?.[0] ?? o.payment_status)

export default function OrdersIndex({ orders, filters, counts }) {
  const { t, n, taka, date } = useT()
  const go = (params) => router.get('/admin/orders', { ...filters, ...params, page: undefined }, { preserveState: true, replace: true })
  const tab = (value, label) => ({ value, label: `${t(label)} (${n(Number(counts[value] ?? 0))})` })

  const columns = [
    {
      title: t('Order'), key: 'number',
      render: (_, o) => (
        <Link href={`/admin/orders/${o.id}`} className='block'>
          <span className='block font-mono font-medium text-ink'>{o.number}</span>
          <span className='block whitespace-nowrap text-xs text-ink-muted'>{o.placed_at && date(o.placed_at)}</span>
        </Link>
      ),
    },
    {
      title: t('Customer'), key: 'customer',
      render: (_, o) => (
        <span className='block'>
          <span className='block'>{o.customer}</span>
          <span className='block text-xs text-ink-muted'>{o.phone} · {o.district}</span>
        </span>
      ),
    },
    {
      title: t('Payment'), key: 'payment',
      render: (_, o) => (
        <span className='block'>
          <span className='block whitespace-nowrap'>{t(METHODS[o.payment_method] ?? o.payment_method)}</span>
          {o.transaction_id && <span className='block font-mono text-xs text-ink-muted'>{o.transaction_id}</span>}
        </span>
      ),
    },
    { title: t('Total'), dataIndex: 'total', align: 'right', render: (v) => <span className='whitespace-nowrap font-medium'>{taka(v)}</span> },
    { title: t('Parcels'), dataIndex: 'parcels', align: 'center', render: (v) => n(v) },
    {
      title: t('Status'), key: 'status',
      render: (_, o) => (
        <span className='flex flex-wrap gap-1'>
          <Tag color={ORDER_STATUS[o.status]?.[1]}>{t(ORDER_STATUS[o.status]?.[0] ?? o.status)}</Tag>
          <Tag color={PAYMENT_STATUS[o.payment_status]?.[1]}>{t(paymentLabel(o))}</Tag>
        </span>
      ),
    },
  ]

  return (
    <div>
      <Head title={t('Orders')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Orders')}</h1>
        <p className='mt-1 text-ink-muted'>{t('Check bKash/Nagad payments and confirm cash-on-delivery orders, oldest first.')}</p>
      </div>

      <div className='mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between'>
        <div className='max-w-full overflow-x-auto'>
          <Segmented value={filters.tab} onChange={(value) => go({ tab: value })}
            options={[tab('to_check', 'Payment to check'), tab('cod_new', 'New cash on delivery'), tab('processing', 'Going ahead'),
              tab('completed', 'Completed'), tab('cancelled', 'Cancelled'), tab('all', 'All')]} />
        </div>
        <Input.Search allowClear className='w-full lg:w-72' defaultValue={filters.q} placeholder={t('Order no., phone, name or Transaction ID')}
          onSearch={(q) => go({ q })} />
      </div>

      <Table columns={columns} rowKey='id' dataSource={orders.data} pagination={false} scroll={{ x: 'max-content' }}
        onRow={(o) => ({ onClick: (e) => { if (!e.target.closest('a')) router.visit(`/admin/orders/${o.id}`) }, className: 'cursor-pointer' })}
        locale={{ emptyText: t('No orders here.') }} />
      {orders.last_page > 1 && (
        <div className='mt-5 flex justify-end'>
          <Pagination current={orders.current_page} total={orders.total} pageSize={orders.per_page} showSizeChanger={false}
            showLessItems onChange={(page) => router.get('/admin/orders', { ...filters, page }, { preserveState: true })} />
        </div>
      )}
    </div>
  )
}
