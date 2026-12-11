import { Head, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import InputError from '../../components/InputError'
import LedgerRows from '../../components/LedgerRows'
import { inputClass } from '../../components/FormField'
import { useT } from '../../lib/i18n'
import { PAYOUT_STATUS, PAYOUT_TYPES } from '../../lib/ledger'
import { when } from '../../lib/dealStatus'

function Stat({ label, value, hint, strong }) {
  return (
    <Card className='p-4'>
      <p className='text-xs text-ink-muted'>{label}</p>
      <p className={`mt-1 tabular-nums ${strong ? 'text-2xl font-semibold text-sage-800' : 'text-lg font-semibold'}`}>{value}</p>
      {hint && <p className='mt-1 text-xs text-ink-muted'>{hint}</p>}
    </Card>
  )
}

/** Ask for free money to be sent to the checked payout account (step 4.2). */
function Withdraw({ summary, minimum, account, waiting }) {
  const { t, taka } = useT()
  const form = useForm({ amount: '' })
  if (!account?.checked) {
    return <p className='text-sm text-warning-text'>{t('Your payout account has not been checked yet. Please contact us.')}</p>
  }
  if (waiting) {
    return <p className='text-sm text-ink-muted'>{t('You have a withdrawal waiting. You can ask again once it is sent.')}</p>
  }
  if (summary.available < minimum) {
    return <p className='text-sm text-ink-muted'>{t('You can withdraw once at least :min is free to withdraw.', { min: taka(minimum) })}</p>
  }
  return (
    <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); form.post('/artist/earnings/withdraw', { preserveScroll: true, onSuccess: () => form.reset() }) }}>
      <label htmlFor='withdraw-amount' className='block text-sm font-medium'>{t('Amount (৳)')}</label>
      <div className='flex flex-wrap gap-2'>
        <input id='withdraw-amount' type='number' inputMode='decimal' min={minimum} max={summary.available} step='0.01' required
          className={`${inputClass} !mt-0 max-w-[12rem]`} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
        <Button type='button' size='sm' variant='outline' onClick={() => form.setData('amount', String(summary.available))}>{t('All of it')}</Button>
        <Button type='submit' size='sm' loading={form.processing}>{t('Request withdrawal')}</Button>
      </div>
      <p className='text-xs text-ink-muted'>{t('From :min to :max, sent to :account. We send it by hand, usually within 2 working days, and email you the transaction ID.', { min: taka(minimum), max: taka(summary.available), account: `${t(PAYOUT_TYPES[account.type] ?? account.type)} ${account.number}` })}</p>
      <InputError message={form.errors.amount} />
    </form>
  )
}

/** A withdrawal set up automatically: send it now with the emailed code, or stop it to use another account. */
function Scheduled({ payout }) {
  const { t, taka, locale } = useT()
  const form = useForm({ code: '' })
  const [stopping, setStopping] = useState(false)
  return (
    <div className='mb-4 rounded-md border border-warning-text/30 bg-warning-bg p-3 text-sm'>
      <p>{t(':amount has been set aside to send to :account. It goes ahead on :time.', { amount: taka(payout.amount), account: payout.account, time: when(locale, payout.release_at) })}</p>
      <form className='mt-2 flex flex-wrap items-center gap-2' onSubmit={(e) => { e.preventDefault(); form.post(`/artist/payouts/${payout.id}/confirm`, { preserveScroll: true }) }}>
        <label htmlFor='payout-code' className='w-full text-xs text-ink-muted'>{t('To have it sent sooner, enter the 6-digit code we emailed you.')}</label>
        <input id='payout-code' type='text' inputMode='numeric' autoComplete='one-time-code' maxLength={6} required className={`${inputClass} !mt-0 w-32 tracking-widest`}
          value={form.data.code} onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, ''))} />
        <Button type='submit' size='sm' loading={form.processing}>{t('Send now')}</Button>
        {stopping ? (
          <span className='flex flex-wrap items-center gap-2'>
            <Button size='sm' variant='danger' onClick={() => router.post(`/artist/payouts/${payout.id}/stop`, {}, { preserveScroll: true })}>{t('Yes, stop it')}</Button>
            <Button size='sm' variant='ghost' onClick={() => setStopping(false)}>{t('Back')}</Button>
          </span>
        ) : <Button size='sm' variant='ghost' onClick={() => setStopping(true)}>{t('Change account')}</Button>}
      </form>
      {stopping && <p className='mt-2 text-xs'>{t('The money goes back to your balance and automatic withdrawals are turned off. To use a different account, contact us: it is checked before any money is sent to it.')}</p>}
      <InputError message={form.errors.code} />
    </div>
  )
}

/** Turn automatic withdrawals on or off. */
function Automatic({ on, minimum, confirmHours }) {
  const { t, taka, n } = useT()
  const [busy, setBusy] = useState(false)
  const flip = (e) => router.post('/artist/earnings/automatic', { on: e.target.checked }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })
  return (
    <label className='mb-4 flex items-start gap-3 rounded-md bg-paper-100 p-3 text-sm'>
      <input type='checkbox' className='mt-1 h-4 w-4 shrink-0' checked={on} disabled={busy} onChange={flip} />
      <span>
        <span className='font-medium'>{t('Withdraw automatically')}</span>
        <span className='block text-xs text-ink-muted'>{t('Once a day, if at least :min is free to withdraw, we set it aside for your checked account and email you a code. You have :hours hours to send it sooner or stop it; then it goes ahead.', { min: taka(minimum), hours: n(confirmHours) })}</span>
      </span>
    </label>
  )
}

/** The artist's own sales or ledger lines for some days, as CSV (step 5.4). */
function Download({ from, to, maxDays }) {
  const { t, n } = useT()
  const [range, setRange] = useState({ from, to })
  const q = `from=${encodeURIComponent(range.from)}&to=${encodeURIComponent(range.to)}`
  return (
    <Card className='mb-6 p-4'>
      <h2 className='mb-1 font-semibold'>{t('Download (CSV)')}</h2>
      <p className='mb-3 text-sm text-ink-muted'>{t('Your sales or money lines for the days you pick, to open in Excel or Google Sheets. At most :days days at a time.', { days: n(maxDays) })}</p>
      <div className='mb-3 flex flex-wrap gap-3 text-sm'>
        <label><span className='mb-1 block text-ink-muted'>{t('From')}</span>
          <input type='date' value={range.from} max={range.to} onChange={(e) => setRange({ ...range, from: e.target.value })} className={inputClass} /></label>
        <label><span className='mb-1 block text-ink-muted'>{t('To')}</span>
          <input type='date' value={range.to} min={range.from} onChange={(e) => setRange({ ...range, to: e.target.value })} className={inputClass} /></label>
      </div>
      <div className='flex flex-wrap gap-2'>
        <a href={`/artist/earnings/export/sales?${q}`} className='rounded-md border border-paper-300 px-3 py-1.5 text-sm hover:border-sage-600'>{t('Delivered artworks')}</a>
        <a href={`/artist/earnings/export/ledger?${q}`} className='rounded-md border border-paper-300 px-3 py-1.5 text-sm hover:border-sage-600'>{t('Money lines')}</a>
      </div>
    </Card>
  )
}

export default function Earnings({ summary, holdDays, rate, minimum, account, automatic, confirmHours, payouts = [], rows, reportFrom, reportTo, maxDays }) {
  const { t, taka, n, date } = useT()
  const { errors } = usePage().props
  const waiting = payouts.some((p) => ['scheduled', 'requested', 'processing'].includes(p.status))
  const scheduled = payouts.find((p) => p.status === 'scheduled')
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

      <Card className='mb-6 p-4'>
        <h2 className='mb-2 font-semibold'>{t('Withdraw money')}</h2>
        {account?.checked && <Automatic on={automatic} minimum={minimum} confirmHours={confirmHours} />}
        {scheduled && <Scheduled payout={scheduled} />}
        <Withdraw summary={summary} minimum={minimum} account={account} waiting={waiting} />
        {errors.payout && <InputError message={errors.payout} />}
        {payouts.length > 0 && (
          <ul className='mt-4 divide-y divide-paper-200 border-t border-paper-200 text-sm'>
            {payouts.map((p) => {
              const [label, tone] = PAYOUT_STATUS[p.status] ?? [p.status, 'neutral']
              return (
                <li key={p.id} className='flex flex-wrap items-center justify-between gap-2 py-2'>
                  <span>
                    <strong className='tabular-nums'>{taka(p.amount)}</strong> <Badge tone={tone}>{t(label)}</Badge>
                    {p.automatic && p.status !== 'scheduled' && <span className='ml-1 text-xs text-ink-muted'>{t('automatic')}</span>}
                    <span className='block text-xs text-ink-muted'>
                      {date(p.at)}
                      {p.reference && ` · ${t('Transaction ID: :reference', { reference: p.reference })}`}
                      {p.note && ` · ${p.note}`}
                    </span>
                  </span>
                  {p.status === 'requested' && (
                    <Button size='sm' variant='ghost' onClick={() => router.post(`/artist/payouts/${p.id}/cancel`, {}, { preserveScroll: true })}>{t('Cancel')}</Button>
                  )}
                </li>
              )
            })}
          </ul>
        )}
      </Card>

      <Download from={reportFrom} to={reportTo} maxDays={maxDays} />

      <h2 className='mb-2 font-semibold'>{t('Every entry')}</h2>
      <LedgerRows rows={rows} />
    </div>
  )
}
