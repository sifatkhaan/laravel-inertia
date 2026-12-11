import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import FormField, { inputClass } from '../../components/FormField'
import InputLabel from '../../components/InputLabel'
import { FiEdit3 } from 'react-icons/fi'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Container from '../../components/ui/Container'
import { COMMISSION_STATUS } from '../../lib/commissions'
import { useT } from '../../lib/i18n'

const WALLETS = { manual_bkash: 'bKash', manual_nagad: 'Nagad' }

/** Sending the advance: to our bKash or Nagad number, then the transaction ID for the team to check. */
function AdvanceForm({ r, numbers }) {
  const { t, taka, date } = useT()
  const form = useForm({ method: 'manual_bkash', sender_number: '', transaction_id: '' })
  const number = numbers?.[form.data.method]
  return (
    <form className='mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm'
      onSubmit={(e) => { e.preventDefault(); form.post(`/custom-requests/${r.id}/advance`, { preserveScroll: true }) }}>
      <p className='font-semibold'>{t('Pay the advance of :amount so the artist can start.', { amount: taka(r.deposit.amount) })}</p>
      <p className='mt-1 text-xs'>{t('It comes off the price when you buy the finished piece. Pay by :date.', { date: date(r.deposit.due_by) })}</p>
      <div className='mt-3 grid gap-x-3 sm:grid-cols-3'>
        <div className='mb-3'>
          <InputLabel htmlFor={`m${r.id}`} value={t('Pay with')} />
          <select id={`m${r.id}`} className={inputClass} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
            {Object.entries(WALLETS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </select>
        </div>
        <FormField id={`s${r.id}`} type='tel' inputMode='tel' maxLength={14} label={t('Your number')} value={form.data.sender_number}
          onChange={(e) => form.setData('sender_number', e.target.value)} error={form.errors.sender_number} />
        <FormField id={`x${r.id}`} maxLength={20} label={t('Transaction ID')} value={form.data.transaction_id}
          onChange={(e) => form.setData('transaction_id', e.target.value)} error={form.errors.transaction_id || form.errors.method} />
      </div>
      {number && <p className='mb-3 text-xs'>{t('Send money to our :name number :number.', { name: WALLETS[form.data.method], number: number.number })}{number.demo && <> ({t('example number')})</>}</p>}
      <Button size='sm' type='submit' loading={form.processing}>{t('I have sent it')}</Button>
    </form>
  )
}

/** What happened to the advance, in one line. */
function AdvanceNote({ r, graceHours }) {
  const { t, taka, n } = useT()
  const d = r.deposit
  if (!d) return null
  const amount = taka(d.amount)
  const text = d.outcome === 'refunded' ? t('Advance :amount sent back. Transaction ID :ref.', { amount, ref: d.refund_reference })
    : d.outcome === 'refund_due' ? t('Advance :amount will be sent back to the number you paid from.', { amount })
    : d.outcome === 'kept' ? t('Advance :amount was kept by the artist for the work done.', { amount })
    : d.outcome === 'applied' ? t('Advance :amount came off your order.', { amount })
    : d.checking ? t('We are checking your advance of :amount.', { amount })
    : d.paid_at ? t('Advance :amount paid. It comes off the price when you buy. Cancel within :hours hours of paying to get it back; later, the artist keeps it.', { amount, hours: n(graceHours) })
    : null
  return text ? <p className='mt-2 rounded-md bg-paper-100 p-2 text-xs'>{text}</p> : null
}

/** The customer's custom artwork requests (step 5.5). */
export default function CommissionIndex({ requests = [], numbers, depositPercent = 0, graceHours = 24 }) {
  const { t, taka, n, date } = useT()
  const { errors, flash } = usePage().props
  const act = (r, what, question) => { if (!question || window.confirm(question)) router.post(`/custom-requests/${r.id}/${what}`, {}, { preserveScroll: true }) }

  return (
    <Container className='max-w-3xl py-8'>
      <Head title={t('Custom artwork requests')} />
      <h1 className='text-2xl font-semibold'>{t('Custom artwork requests')}</h1>
      <p className='mt-1 text-sm text-ink-muted'>{t('Ask an artist from their page. You pay the rest when the finished piece is ready and you buy it.')}</p>
      {depositPercent > 0 && <p className='mt-1 text-sm text-ink-muted'>{t('When you accept a price, you pay :percent% of it in advance; the rest when you buy the finished piece.', { percent: n(depositPercent) })}</p>}
      {flash?.success && <Alert tone='success' className='mt-4'>{flash.success}</Alert>}
      {errors.request && <Alert tone='danger' className='mt-4'>{errors.request}</Alert>}
      {requests.length === 0 ? (
        <div className='mt-10 text-center text-ink-muted'><FiEdit3 aria-hidden className='mx-auto mb-2 text-3xl' />{t('You have not asked for a custom artwork yet.')}</div>
      ) : (
        <ul className='mt-6 space-y-4'>
          {requests.map((r) => {
            const [label, tone] = COMMISSION_STATUS[r.status] ?? [r.status, 'neutral']
            return (
              <li key={r.id} className='rounded-lg border border-paper-200 p-4'>
                <div className='flex flex-wrap items-center justify-between gap-2'>
                  <Link href={r.artist_url ?? '#'} className='font-semibold hover:underline'>{r.artist}</Link>
                  <Badge tone={r.ordered ? 'success' : tone}>{r.ordered ? t('Ordered') : t(label)}</Badge>
                </div>
                <p className='mt-2 whitespace-pre-line text-sm'>{r.brief}</p>
                <p className='mt-2 text-xs text-ink-muted'>
                  {[r.size, r.medium, t('Budget :amount', { amount: taka(r.budget) }), r.wanted_by && t('Wanted by :date', { date: date(r.wanted_by) }), date(r.at)].filter(Boolean).join(' · ')}
                </p>
                {r.quote_price && (
                  <div className='mt-3 rounded-md bg-paper-100 p-3 text-sm'>
                    <p><strong>{taka(r.quote_price)}</strong> · {t('about :days days', { days: n(r.quote_days) })}</p>
                    {r.status === 'quoted' && r.quote_expires_at && <p className='text-xs text-ink-muted'>{t('Accept by :date', { date: date(r.quote_expires_at) })}</p>}
                  </div>
                )}
                {r.artist_note && <p className='mt-2 text-sm text-ink-muted'>“{r.artist_note}”</p>}
                {r.status === 'deposit' && !r.deposit?.checking && <AdvanceForm r={r} numbers={numbers} />}
                <AdvanceNote r={r} graceHours={graceHours} />
                <div className='mt-3 flex flex-wrap gap-2'>
                  {r.status === 'quoted' && <Button size='sm' onClick={() => act(r, 'accept', (depositPercent > 0 ? t('Accept :price? You then pay :advance in advance and the artist starts.', { price: taka(r.quote_price), advance: taka(Math.round(r.quote_price * depositPercent / 100)) }) : t('Accept :price? The artist will start making it.', { price: taka(r.quote_price) })))}>{t('Accept the price')}</Button>}
                  {r.artwork_url && !r.ordered && <Button size='sm' href={r.artwork_url}>{t('See and buy it')}</Button>}
                  {['requested', 'quoted', 'deposit', 'making', 'ready'].includes(r.status) && !r.ordered && !r.deposit?.checking && (
                    <Button size='sm' variant='ghost' onClick={() => act(r, 'cancel', r.deposit?.paid_at && !r.deposit.outcome ? t('Cancel this request? If you paid the advance more than :hours hours ago, the artist keeps it.', { hours: n(graceHours) }) : t('Cancel this request?'))}>{t('Cancel request')}</Button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </Container>
  )
}
