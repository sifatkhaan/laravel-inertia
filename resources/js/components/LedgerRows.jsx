import { useT } from '../lib/i18n'
import { LEDGER_KIND } from '../lib/ledger'
import Pagination from './ui/Pagination'

/** The ledger lines, newest first: what, how much, the balance after it, and when held money is released. */
export default function LedgerRows({ rows, team = false }) {
  const { t, taka, date } = useT()
  const items = rows.data ?? []
  if (items.length === 0) {
    return <p className='rounded-md border border-dashed border-paper-400 p-8 text-center text-ink-muted'>{t('Nothing in the ledger yet. Your sales appear here once a parcel is delivered.')}</p>
  }
  return (
    <>
      <ul className='divide-y divide-paper-200 rounded-md border border-paper-300 bg-white'>
        {items.map((r) => (
          <li key={r.id} className='flex items-start justify-between gap-3 p-3 text-sm'>
            <div className='min-w-0'>
              <p className='font-medium'>{t(LEDGER_KIND[r.kind] ?? r.kind)}</p>
              {r.description && <p className='break-words text-xs text-ink-muted'>{r.description}</p>}
              <p className='text-xs text-ink-muted'>
                {date(r.at)}
                {r.held && <span className='mt-1 block w-fit rounded-sm bg-warning-bg px-1.5 text-warning-text'>{t('Held until :date', { date: date(r.available_at) })}</span>}
                {team && r.by && <span className='ml-2'>{t('by :name', { name: r.by })}</span>}
              </p>
            </div>
            <div className='shrink-0 text-right'>
              <p className={`font-semibold tabular-nums ${r.amount < 0 ? 'text-danger-text' : 'text-success-text'}`}>{r.amount < 0 ? '−' : '+'}{taka(Math.abs(r.amount))}</p>
              <p className='text-xs text-ink-muted tabular-nums'>{t('Balance :amount', { amount: taka(r.balance) })}</p>
            </div>
          </li>
        ))}
      </ul>
      <Pagination links={rows.links} className='mt-4' />
    </>
  )
}
