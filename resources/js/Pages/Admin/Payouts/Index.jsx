import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import { Alert, Button, Card, Empty, Input, Segmented, Tag } from 'antd'
import { CheckOutlined, EyeOutlined, SendOutlined } from '@ant-design/icons'
import InputError from '../../../components/InputError'
import { useT } from '../../../lib/i18n'
import { PAYOUT_STATUS, PAYOUT_TYPES } from '../../../lib/ledger'

const TONE = { warning: 'gold', sage: 'blue', success: 'green', danger: 'red', neutral: 'default' }

/** The full account number, fetched only when someone is about to send money (every look is logged). */
function FullNumber({ id }) {
  const { t } = useT()
  const [number, setNumber] = useState(null)
  const [failed, setFailed] = useState(false)
  const show = async () => {
    setFailed(false)
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '')
    const res = await fetch(`/admin/payouts/${id}/number`, { method: 'POST', headers: { 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
    if (res.ok) {
      setNumber((await res.json()).number)
    } else {
      setFailed(true)
    }
  }
  if (number) {
    return <span className='font-mono text-base font-semibold' aria-live='polite'>{number}</span>
  }
  return (
    <>
      <Button size='small' icon={<EyeOutlined />} onClick={show}>{t('Show the full number')}</Button>
      {failed && <span className='ml-2 text-xs text-danger-text'>{t('Could not load it. Reload the page and try again.')}</span>}
    </>
  )
}

function Actions({ payout, me }) {
  const { t } = useT()
  const [mode, setMode] = useState(null)
  const paid = useForm({ reference: '' })
  const reject = useForm({ note: '' })
  const mine = payout.status === 'requested' || payout.by?.id === me
  if (!mine) {
    return <p className='text-xs text-ink-muted'>{t(':name is sending this one.', { name: payout.by?.name })}</p>
  }
  if (mode === 'paid') {
    return (
      <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); paid.post(`/admin/payouts/${payout.id}/paid`, { preserveScroll: true }) }}>
        <Input maxLength={50} placeholder={t('Transaction ID, e.g. 9JK4ABCD12')} value={paid.data.reference} onChange={(e) => paid.setData('reference', e.target.value)} aria-label={t('Transaction ID')} />
        <InputError message={paid.errors.reference || paid.errors.payout} />
        <div className='flex gap-2'>
          <Button type='primary' htmlType='submit' icon={<CheckOutlined />} loading={paid.processing}>{t('Mark as sent')}</Button>
          <Button onClick={() => setMode(null)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  if (mode === 'reject') {
    return (
      <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); reject.post(`/admin/payouts/${payout.id}/reject`, { preserveScroll: true }) }}>
        <Input maxLength={300} placeholder={t('Reason the artist will see, e.g. the account name does not match')} value={reject.data.note} onChange={(e) => reject.setData('note', e.target.value)} aria-label={t('Reason')} />
        <InputError message={reject.errors.note || reject.errors.payout} />
        <div className='flex gap-2'>
          <Button danger htmlType='submit' loading={reject.processing}>{t('Not sent')}</Button>
          <Button onClick={() => setMode(null)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  return (
    <div className='flex flex-wrap gap-2'>
      {payout.status === 'requested' && <Button icon={<SendOutlined />} onClick={() => router.post(`/admin/payouts/${payout.id}/start`, {}, { preserveScroll: true })}>{t('I am sending this')}</Button>}
      <Button type='primary' icon={<CheckOutlined />} onClick={() => setMode('paid')}>{t('Mark as sent')}</Button>
      <Button danger onClick={() => setMode('reject')}>{t('Not sent')}</Button>
    </div>
  )
}

export default function Payouts({ tab, open, me, payouts }) {
  const { t, n, taka, date } = useT()
  const items = payouts.data ?? []
  return (
    <div className='max-w-4xl'>
      <Head title={t('Withdrawals')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Withdrawals')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Send the amount to the account shown, then enter the transaction ID. The money was already taken out of the artist’s balance when they asked; if you choose “Not sent”, it goes back.')}</p>
      <Segmented className='mb-4' value={tab} onChange={(v) => router.get('/admin/payouts', v === 'open' ? {} : { tab: v }, { preserveState: true })}
        options={[{ value: 'open', label: `${t('To send')} (${n(open)})` }, { value: 'paid', label: t('Sent') }, { value: 'closed', label: t('Not sent or cancelled') }]} />
      {items.length === 0 ? <Card><Empty description={t('Nothing here.')} /></Card> : items.map((p) => {
        const [label, tone] = PAYOUT_STATUS[p.status] ?? [p.status, 'neutral']
        return (
          <Card key={p.id} size='small' className='mb-3'>
            <div className='flex flex-wrap items-center gap-2'>
              <strong className='text-lg tabular-nums'>{taka(p.amount)}</strong>
              <Tag color={TONE[tone]}>{t(label)}</Tag>
              <Link href={`/admin/ledger/${p.artist.id}`} className='font-medium hover:underline'>{p.artist.name}</Link>
              <span className='ml-auto text-xs text-ink-muted'>{date(p.at)}</span>
            </div>
            {p.account && (
              <div className='mt-2 rounded bg-paper-100 p-2 text-sm'>
                <p><strong>{t(PAYOUT_TYPES[p.account.type] ?? p.account.type)}</strong> · {p.account.name}</p>
                {p.account.bank && <p className='text-xs text-ink-muted'>{[p.account.bank, p.account.branch, p.account.routing && `${t('Routing')} ${p.account.routing}`].filter(Boolean).join(' · ')}</p>}
                <p className='mt-1'>{['requested', 'processing'].includes(p.status) ? <FullNumber id={p.id} /> : <span className='font-mono'>{p.account.number}</span>}</p>
                {!p.account.checked && <Alert className='mt-2' type='warning' showIcon message={t('This account has not been checked. Do not send money until it is.')} />}
              </div>
            )}
            {p.reference && <p className='mt-2 text-sm'>{t('Transaction ID: :reference', { reference: p.reference })}{p.by && ` · ${t('by :name', { name: p.by.name })}`}{p.done_at && ` · ${date(p.done_at)}`}</p>}
            {p.note && <p className='mt-2 text-sm text-ink-muted'>{t('Reason: :note', { note: p.note })}</p>}
            {p.status === 'scheduled' && <p className='mt-2 text-sm text-ink-muted'>{t('Set up automatically. Waiting for the artist to confirm, or until :time; then it can be sent.', { time: date(p.release_at) })}</p>}
            {['requested', 'processing'].includes(p.status) && <div className='mt-3'><Actions payout={p} me={me} /></div>}
          </Card>
        )
      })}
      {payouts.links?.length > 3 && (
        <div className='mt-4 flex flex-wrap gap-2'>
          {payouts.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
        </div>
      )}
    </div>
  )
}
