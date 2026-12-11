import { Head, router, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Empty, Input, InputNumber, Space, Tag } from 'antd'
import { useState } from 'react'
import { useT } from '../../lib/i18n'

const WALLETS = { manual_bkash: 'bKash', manual_nagad: 'Nagad' }
const OUTCOMES = { applied: ['Used in an order', 'blue'], refunded: ['Sent back', 'green'], kept: ['Kept by the artist', 'orange'] }

function Row({ d, children }) {
  const { t, taka, date } = useT()
  return (
    <Card size='small'>
      <p className='font-semibold'>#{d.id} · {d.customer} → {d.artist}</p>
      <p className='text-sm'>{t('Advance')} <strong>{taka(d.amount)}</strong> · {t('Price')} {taka(d.price)}</p>
      {d.payment && (
        <p className='text-sm text-ink-muted'>
          {WALLETS[d.payment.method] ?? d.payment.method} · {d.payment.sender} · <span className='font-mono'>{d.payment.transaction_id}</span> · {date(d.payment.at)}
        </p>
      )}
      {d.own ? <p className='mt-2 text-xs text-ink-muted'>{t('This is your own request; someone else must act on it.')}</p> : children}
    </Card>
  )
}

function Check({ d }) {
  const { t } = useT()
  const [amount, setAmount] = useState(null)
  const [reason, setReason] = useState('')
  const post = (what, data) => router.post(`/admin/advances/${d.id}/${what}`, data, { preserveScroll: true })
  return (
    <Space wrap className='mt-2'>
      <InputNumber placeholder={t('Amount received')} min={1} value={amount} onChange={setAmount} />
      <Button type='primary' disabled={!amount} onClick={() => post('verify', { amount })}>{t('Mark as received')}</Button>
      <Input placeholder={t('Why not found')} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} />
      <Button danger disabled={!reason.trim()} onClick={() => post('reject', { reason })}>{t('Not found')}</Button>
    </Space>
  )
}

function Refund({ d }) {
  const { t } = useT()
  const [ref, setRef] = useState('')
  return (
    <Space wrap className='mt-2'>
      <span className='text-xs'>{t('Send it to :number, then enter the transaction ID.', { number: d.payment?.sender ?? '—' })}</span>
      <Input placeholder={t('Transaction ID')} maxLength={20} value={ref} onChange={(e) => setRef(e.target.value)} />
      <Button type='primary' disabled={ref.trim().length < 8} onClick={() => router.post(`/admin/advances/${d.id}/refund`, { reference: ref }, { preserveScroll: true })}>{t('Record refund')}</Button>
    </Space>
  )
}

/** Advances for custom artworks: check the ones sent, send back the ones owed. */
export default function CommissionDeposits({ canCheck, canRefund, toCheck = [], toRefund = [], recent = [] }) {
  const { t, taka, date } = useT()
  const { flash, errors } = usePage().props
  const error = errors && Object.values(errors)[0]
  return (
    <div className='max-w-4xl space-y-6'>
      <Head title={t('Custom artwork advances')} />
      <div>
        <h1 className='mb-1 text-2xl font-semibold'>{t('Custom artwork advances')}</h1>
        <p className='text-sm text-ink-muted'>{t('Check each advance in the bKash or Nagad statement before the artist starts. Advances owed back go to the number they came from.')}</p>
      </div>
      {flash?.success && <Alert type='success' showIcon message={flash.success} />}
      {error && <Alert type='error' showIcon message={error} />}
      <section>
        <h2 className='mb-2 text-lg font-semibold'>{t('To check')}</h2>
        {toCheck.length === 0 ? <Card><Empty description={t('Nothing to check.')} /></Card>
          : <div className='space-y-3'>{toCheck.map((d) => <Row key={d.id} d={d}>{canCheck && <Check d={d} />}</Row>)}</div>}
      </section>
      <section>
        <h2 className='mb-2 text-lg font-semibold'>{t('To send back')}</h2>
        {toRefund.length === 0 ? <Card><Empty description={t('Nothing to send back.')} /></Card>
          : <div className='space-y-3'>{toRefund.map((d) => <Row key={d.id} d={d}>{canRefund && <Refund d={d} />}</Row>)}</div>}
      </section>
      {recent.length > 0 && (
        <section>
          <h2 className='mb-2 text-lg font-semibold'>{t('Recently settled')}</h2>
          <Card size='small'>
            <ul className='divide-y divide-paper-200 text-sm'>
              {recent.map((d) => {
                const [label, color] = OUTCOMES[d.outcome] ?? [d.outcome, 'default']
                return (
                  <li key={d.id} className='flex flex-wrap items-center justify-between gap-2 py-2'>
                    <span>#{d.id} · {d.customer} → {d.artist} · {taka(d.amount)}</span>
                    <span><Tag color={color}>{t(label)}</Tag>{d.reference && <span className='font-mono text-xs'>{d.reference} </span>}<span className='text-xs text-ink-muted'>{date(d.settled_at)}</span></span>
                  </li>
                )
              })}
            </ul>
          </Card>
        </section>
      )}
    </div>
  )
}
