import { Head, Link, usePage } from '@inertiajs/react'
import { FiBox, FiDollarSign, FiImage, FiShoppingBag, FiTrendingUp, FiUserPlus, FiUsers } from 'react-icons/fi'
import Badge from '../../components/ui/Badge'
import { BarList, HUE, Panel, PeriodPicker, STATE, StatCard, TodoList, TrendChart, TrendKey, useTrend } from '../../components/Dashboard'
import { useT } from '../../lib/i18n'

const METHOD = { cod: 'Cash on delivery', manual_bkash: 'bKash', manual_nagad: 'Nagad', sslcommerz: 'Online payment' }
const STATUS_TAB = { pending: 'to_check', processing: 'processing', completed: 'completed', cancelled: 'cancelled' }
const METHOD_COLOR = { cod: HUE.aqua.solid, manual_bkash: '#ec4647', manual_nagad: '#f2a600', sslcommerz: HUE.blue.solid }
const STATUS_COLOR = { pending: STATE.warning, processing: STATE.info, completed: STATE.good, cancelled: STATE.neutral }
const STATUS_TONE = { pending: 'warning', processing: 'info', completed: 'success', cancelled: 'neutral' }
const STAFF_STATUS = { pending: 'Waiting', processing: 'In progress', completed: 'Completed', cancelled: 'Cancelled' }

export default function Dashboard({ period, monthly, canSeeMoney, stats, attention, series, orderStatus, paymentMethods, topArtists, topCategories, recentOrders }) {
  const { auth } = usePage().props
  const { t, n, taka, date } = useT()
  const trend = useTrend()
  const ranked = (r) => { const tr = trend(r.total, r.previous); return { value: r.total, display: taka(r.total), trend: tr, color: tr?.color } }
  const periodText = { '7d': t('last 7 days'), '30d': t('last 30 days'), '90d': t('last 90 days'), '12m': t('last 12 months') }[period]

  return (
    <div className='space-y-5'>
      <Head title={t('Dashboard')} />

      <div className='flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between'>
        <div className='min-w-0'>
          <h1 className='text-2xl font-semibold sm:text-3xl'>{t('Dashboard')}</h1>
          <p className='mt-1 text-sm text-ink-muted'>{t('Welcome, :name!', { name: auth?.user?.name })} {t('Figures for the :period.', { period: periodText })}</p>
        </div>
        <div className='overflow-x-auto'><PeriodPicker value={period} url='/admin/dashboard' /></div>
      </div>

      <div className='grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6'>
        {stats.sales && <StatCard icon={<FiTrendingUp />} hue='blue' label={t('Sales')} value={taka(stats.sales.value)} stat={stats.sales} />}
        {stats.earnings && <StatCard icon={<FiDollarSign />} hue='green' label={t('Our earnings')} value={taka(stats.earnings.value)} stat={stats.earnings} />}
        {stats.orders && <StatCard icon={<FiShoppingBag />} hue='orange' label={t('Orders')} value={n(stats.orders.value)} stat={stats.orders} />}
        <StatCard icon={<FiUserPlus />} hue='violet' label={t('New accounts')} value={n(stats.customers.value)} stat={stats.customers} />
        <StatCard icon={<FiImage />} hue='magenta' label={t('Artworks on sale')} value={n(stats.artworks.value)} hint={t('Right now')} />
        <StatCard icon={<FiUsers />} hue='aqua' label={t('Active artists')} value={n(stats.artists.value)} hint={t('Right now')} />
      </div>

      <div className='grid gap-5 lg:grid-cols-3'>
        {series ? (
          <Panel className='lg:col-span-2' title={canSeeMoney ? t('Sales over time') : t('Orders over time')}>
            <TrendChart
              data={canSeeMoney ? series : series.map((d) => ({ ...d, value: d.count }))}
              monthly={monthly}
              hue={canSeeMoney ? 'blue' : 'orange'}
              format={canSeeMoney ? taka : (v) => t(':count orders', { count: n(v) })}
              countLabel={canSeeMoney ? (c) => t(':count orders', { count: n(c) }) : null}
            />
          </Panel>
        ) : null}
        <Panel className={series ? '' : 'lg:col-span-3'} title={t('Needs your attention')}>
          <TodoList items={attention} />
        </Panel>
      </div>

      {(orderStatus || topArtists) && (
        <div className='grid gap-5 md:grid-cols-2 xl:grid-cols-4'>
          {topArtists && (
            <Panel title={t('Top artists')}>
              <BarList rows={topArtists.map((a) => ({ label: a.name, ...ranked(a) }))} />
              {topArtists.length > 0 && <TrendKey />}
            </Panel>
          )}
          {topCategories && (
            <Panel title={t('Top categories')}>
              <BarList rows={topCategories.map((c) => ({ label: c.name ?? t('No category'), ...ranked(c) }))} />
              {topCategories.length > 0 && <TrendKey />}
            </Panel>
          )}
          {orderStatus && (
            <Panel title={t('Orders by status')}>
              <BarList rows={orderStatus.map((s) => ({ key: s.status, label: t(STAFF_STATUS[s.status] ?? s.status), value: s.count, display: n(s.count), color: STATUS_COLOR[s.status], href: `/admin/orders?tab=${STATUS_TAB[s.status] ?? 'all'}` }))} />
            </Panel>
          )}
          {paymentMethods && (
            <Panel title={t('How customers pay')}>
              <BarList rows={paymentMethods.map((m) => ({ key: m.method, label: t(METHOD[m.method] ?? m.method), value: m.count, color: METHOD_COLOR[m.method], display: t(':count orders', { count: n(m.count) }) }))} />
            </Panel>
          )}
        </div>
      )}

      {recentOrders && (
        <Panel title={t('Latest orders')} action={<Link href='/admin/orders?tab=all' className='text-sm font-medium text-sage-700 hover:underline'>{t('See all')}</Link>}>
          {recentOrders.length === 0 ? <p className='py-4 text-center text-sm text-ink-muted'>{t('No orders yet')}</p> : (
            <ul className='divide-y divide-paper-200'>
              {recentOrders.map((o) => (
                <li key={o.id}>
                  <Link href={`/admin/orders/${o.id}`} className='flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2.5 text-sm hover:bg-paper-50'>
                    <span className='flex min-w-0 items-center gap-2'>
                      <FiBox aria-hidden className='shrink-0 text-ink-soft' />
                      <span className='font-mono text-xs'>{o.number}</span>
                      <span className='truncate text-ink-muted'>{o.customer}</span>
                    </span>
                    <span className='flex items-center gap-3'>
                      <span className='text-xs text-ink-muted'>{date(o.placed_at)}</span>
                      <Badge className='whitespace-nowrap' tone={STATUS_TONE[o.status] ?? 'neutral'}>{t(STAFF_STATUS[o.status] ?? o.status)}</Badge>
                      <span className='w-24 text-right font-medium'>{taka(o.total)}</span>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Panel>
      )}
    </div>
  )
}
