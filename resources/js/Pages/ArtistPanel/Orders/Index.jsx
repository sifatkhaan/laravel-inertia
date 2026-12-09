import { Head, Link } from '@inertiajs/react'
import { FiClock, FiPackage } from 'react-icons/fi'
import Badge from '../../../components/ui/Badge'
import Pagination from '../../../components/ui/Pagination'
import { useT } from '../../../lib/i18n'
import { PARCEL_STATUS } from './status'

const TABS = [
  ['to_confirm', 'To confirm'],
  ['to_pack', 'To pack'],
  ['to_send', 'To send'],
  ['on_the_way', 'On the way'],
  ['delivered', 'Delivered'],
  ['cancelled', 'Cancelled'],
]

export default function ArtistOrders({ parcels, tab, counts }) {
  const { t, n, taka, date } = useT()
  const items = parcels.data ?? []

  return (
    <div>
      <Head title={t('Orders')} />
      <div className='mb-5'>
        <h1 className='text-2xl font-semibold sm:text-3xl'>{t('Orders')}</h1>
        <p className='text-sm text-ink-muted'>{t('Confirm each order, pack it well with photos, then hand it to the courier.')}</p>
      </div>

      <nav aria-label={t('Filter by status')} className='-mx-1 mb-5 flex gap-1 overflow-x-auto pb-1'>
        {TABS.map(([key, label]) => (
          <Link key={key} href={`/artist/orders?tab=${key}`} preserveScroll
            aria-current={tab === key ? 'page' : undefined}
            className={`shrink-0 rounded-full px-3 py-1.5 text-sm ${tab === key ? 'bg-ink text-white' : 'bg-paper-200 text-ink-muted hover:text-ink'}`}>
            {t(label)} <span className='opacity-70'>{n(counts[key] ?? 0)}</span>
          </Link>
        ))}
      </nav>

      {items.length === 0 ? (
        <div className='rounded-md border border-dashed border-paper-400 p-8 text-center'>
          <FiPackage aria-hidden className='mx-auto text-3xl text-ink-soft' />
          <p className='mt-3 text-ink-muted'>{t('Nothing here.')}</p>
        </div>
      ) : (
        <ul className='divide-y divide-paper-200 rounded-md border border-paper-300 bg-white'>
          {items.map((p) => {
            const [label, tone] = PARCEL_STATUS[p.status] ?? [p.status, 'neutral']
            return (
              <li key={p.id}>
                <Link href={`/artist/orders/${p.id}`} className='flex gap-3 p-3 hover:bg-paper-50 sm:gap-4 sm:p-4'>
                  <span className='h-16 w-16 shrink-0 overflow-hidden rounded bg-paper-200'>
                    {p.image_url && <img src={p.image_url} alt='' className='h-full w-full object-cover' loading='lazy' />}
                  </span>
                  <span className='min-w-0 flex-1'>
                    <span className='flex flex-wrap items-center gap-2'>
                      <span className='font-mono text-sm font-semibold text-ink'>{p.number}</span>
                      <Badge tone={tone}>{t(label)}</Badge>
                    </span>
                    <span className='mt-0.5 block truncate text-sm'>
                      {p.title}{p.count > 1 && ` ${t('and :count more', { count: n(p.count - 1) })}`}
                    </span>
                    <span className='mt-0.5 block text-xs text-ink-muted'>
                      {p.district} · {date(p.placed_at)} · {t('you get :amount', { amount: taka(p.earning) })}
                    </span>
                    {p.confirm_by && (
                      <span className='mt-1 flex items-center gap-1 text-xs text-warning-text'>
                        <FiClock aria-hidden /> {t('Confirm by :date', { date: date(p.confirm_by) })}
                      </span>
                    )}
                  </span>
                </Link>
              </li>
            )
          })}
        </ul>
      )}
      <Pagination links={parcels.links} className='mt-6' />
    </div>
  )
}
