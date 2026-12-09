import { Head } from '@inertiajs/react'
import Card from '../../components/ui/Card'
import LedgerRows from '../../components/LedgerRows'
import { useT } from '../../lib/i18n'

function Stat({ label, value, hint, strong }) {
  return (
    <Card className='p-4'>
      <p className='text-xs text-ink-muted'>{label}</p>
      <p className={`mt-1 tabular-nums ${strong ? 'text-2xl font-semibold text-sage-800' : 'text-lg font-semibold'}`}>{value}</p>
      {hint && <p className='mt-1 text-xs text-ink-muted'>{hint}</p>}
    </Card>
  )
}

export default function Earnings({ summary, holdDays, rate, rows }) {
  const { t, taka, n } = useT()
  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={t('Earnings')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Earnings')}</h1>
      <p className='mb-5 text-sm text-ink-muted'>
        {t('When a parcel is delivered, the sale is added here and our :rate% commission is taken off. The money is held for :days days, while the customer can still return it, and then it can be withdrawn.', { rate: n(rate), days: n(holdDays) })}
      </p>
      <div className='mb-6 grid grid-cols-2 gap-3 md:grid-cols-4'>
        <Stat strong label={t('Can be withdrawn')} value={taka(summary.available)} />
        <Stat label={t('Held for now')} value={taka(summary.held)} hint={t('Released after the return window')} />
        <Stat label={t('Total sales')} value={taka(summary.sales)} />
        <Stat label={t('Commission')} value={taka(summary.commission)} />
      </div>
      {summary.balance < 0 && <p className='mb-4 rounded-md bg-warning-bg p-3 text-sm text-warning-text'>{t('Your balance is below zero after a correction or refund. It will be taken from your next sales.')}</p>}
      <h2 className='mb-2 font-semibold'>{t('Every entry')}</h2>
      <LedgerRows rows={rows} />
    </div>
  )
}
