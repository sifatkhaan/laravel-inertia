import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import { Alert, Button, Card, Checkbox, Empty, Image, Input, InputNumber, Segmented, Tag } from 'antd'
import { CheckOutlined, EyeOutlined, RollbackOutlined } from '@ant-design/icons'
import InputError from '../../../components/InputError'
import { useT } from '../../../lib/i18n'
import { RETURN_REASONS, RETURN_STATUS } from '../../../lib/ledger'

const TONE = { warning: 'gold', sage: 'blue', success: 'green', danger: 'red', neutral: 'default' }

/** The full refund number, fetched only when someone is about to send money (every look is logged). */
function FullNumber({ url, masked }) {
  const { t } = useT()
  const [number, setNumber] = useState(null)
  const [failed, setFailed] = useState(false)
  const show = async () => {
    setFailed(false)
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '')
    const res = await fetch(url, { method: 'POST', headers: { 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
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
    <span className='inline-flex flex-wrap items-center gap-2'>
      <span className='font-mono'>{masked}</span>
      <Button size='small' icon={<EyeOutlined />} onClick={show}>{t('Show the full number')}</Button>
      {failed && <span className='text-xs text-danger-text'>{t('Could not load it. Reload the page and try again.')}</span>}
    </span>
  )
}

/** How the refund is worked out: what the order was, what came in, and what this artwork's return pays back. */
function Breakdown({ q }) {
  const { t, taka } = useT()
  const row = (label, value, opts = {}) => (
    <div className={'flex justify-between gap-3 py-0.5' + (opts.total ? ' mt-1 border-t border-paper-300 pt-1 font-semibold' : '')}>
      <span className={opts.muted ? 'text-ink-muted' : ''}>{label}</span>
      <span className={'tabular-nums ' + (opts.minus ? 'text-red-700' : '')}>{opts.minus ? '− ' : ''}{taka(value)}</span>
    </div>
  )
  return (
    <div className='rounded border border-paper-300 bg-paper-50 p-3 text-sm'>
      <p className='mb-1 font-medium'>{t('How the refund is worked out')}</p>
      {row(t('Order total'), q.order_total, { muted: true })}
      {row(t('Received for this order'), q.received, { muted: true })}
      {q.refunded > 0 && row(t('Already sent back on this order'), q.refunded, { muted: true, minus: true })}
      <div className='my-2 border-t border-dashed border-paper-300' />
      {row(t('Artwork price'), q.price)}
      {q.gift_wrap > 0 && row(t('Gift wrap'), q.gift_wrap)}
      {q.coupon > 0 && row(t('Coupon discount on this artwork'), q.coupon, { minus: true })}
      {q.delivery > 0 && row(t('Delivery charge'), q.delivery)}
      {q.packing > 0 && row(t('Packing charge'), q.packing)}
      {q.insurance > 0 && row(t('Insurance'), q.insurance)}
      {row(t('Paid for this artwork'), q.paid, { total: true })}
      {q.delivery > 0 && row(t('Delivery charge kept (the customer pays it)'), q.delivery, { minus: true })}
      {q.packing > 0 && row(t('Packing charge kept (the customer pays it)'), q.packing, { minus: true })}
      {row(t('Can be refunded'), q.max, { total: true })}
      {q.max < q.full && <p className='mt-1 text-xs text-ink-muted'>{t('Limited to what was received and not yet sent back on this order.')}</p>}
      <p className='mt-1 text-xs text-ink-muted'>{t('Delivery and packing are kept; the rest, insurance included, goes back. Give less only as agreed with the customer, for example when they keep the artwork.')}</p>
    </div>
  )
}

function Refund({ action, amountMax, withAmount, initial }) {
  const { t, taka } = useT()
  const form = useForm({ reference: '', amount: initial ?? amountMax })
  return (
    <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); form.post(action, { preserveScroll: true }) }}>
      {withAmount && (
        <label className='block text-sm'>
          {t('Amount to send back (up to :max)', { max: taka(amountMax) })}
          <InputNumber className='mt-1 block w-full' min={1} max={amountMax} step={1} value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
        </label>
      )}
      <InputError message={form.errors.amount} />
      <Input maxLength={50} placeholder={t('Transaction ID, e.g. 9JK4ABCD12')} value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} aria-label={t('Transaction ID')} />
      <InputError message={form.errors.reference || form.errors.refund || form.errors.return} />
      <Button type='primary' htmlType='submit' icon={<CheckOutlined />} loading={form.processing}>{t('Money sent back')}</Button>
    </form>
  )
}

function Decide({ r }) {
  const { t, taka } = useT()
  const [mode, setMode] = useState(null)
  const approve = useForm({ amount: r.quote.max, needs_return: true, note: '' })
  const reject = useForm({ note: '' })
  if (mode === 'approve') {
    return (
      <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); approve.post(`/admin/returns/${r.id}/approve`, { preserveScroll: true }) }}>
        <Breakdown q={r.quote} />
        <label className='block text-sm'>
          {t('Amount to refund (up to :max)', { max: taka(r.quote.max) })}
          <InputNumber className='mt-1 block w-full' min={1} max={r.quote.max} step={1} value={approve.data.amount} onChange={(v) => approve.setData('amount', v)} />
        </label>
        <InputError message={approve.errors.amount} />
        <Checkbox checked={approve.data.needs_return} onChange={(e) => approve.setData('needs_return', e.target.checked)}>{t('The artwork must come back before the refund')}</Checkbox>
        <Input.TextArea maxLength={500} rows={2} placeholder={t('Note for the customer (optional)')} value={approve.data.note} onChange={(e) => approve.setData('note', e.target.value)} />
        <InputError message={approve.errors.return} />
        <div className='flex gap-2'>
          <Button type='primary' htmlType='submit' loading={approve.processing}>{t('Accept the return')}</Button>
          <Button onClick={() => setMode(null)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  if (mode === 'reject') {
    return (
      <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); reject.post(`/admin/returns/${r.id}/reject`, { preserveScroll: true }) }}>
        <Input maxLength={500} placeholder={t('Reason the customer will see')} value={reject.data.note} onChange={(e) => reject.setData('note', e.target.value)} aria-label={t('Reason')} />
        <InputError message={reject.errors.note || reject.errors.return} />
        <div className='flex gap-2'>
          <Button danger htmlType='submit' loading={reject.processing}>{t('Turn down')}</Button>
          <Button onClick={() => setMode(null)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  return (
    <div className='flex flex-wrap gap-2'>
      <Button type='primary' onClick={() => setMode('approve')}>{t('Accept the return')}</Button>
      <Button danger onClick={() => setMode('reject')}>{t('Turn down')}</Button>
    </div>
  )
}

function Received({ r }) {
  const { t } = useT()
  const form = useForm({ restock: false, courier_cost: null })
  return (
    <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); form.post(`/admin/returns/${r.id}/received`, { preserveScroll: true }) }}>
      <Checkbox checked={form.data.restock} onChange={(e) => form.setData('restock', e.target.checked)}>{t('It is in good condition: put it back on sale')}</Checkbox>
      <label className='block text-sm'>
        {t('What we paid the courier to bring it back (you can add it later)')}
        <InputNumber className='mt-1 block w-full max-w-[12rem]' min={0} max={100000} addonBefore='৳' value={form.data.courier_cost} onChange={(v) => form.setData('courier_cost', v)} />
      </label>
      <InputError message={form.errors.courier_cost || form.errors.return} />
      <div className='flex flex-wrap gap-2'>
        <Button type='primary' htmlType='submit' icon={<RollbackOutlined />} loading={form.processing}>{t('The artwork is back')}</Button>
        <Button danger onClick={() => {
          const note = window.prompt(t('Reason the customer will see'))
          if (note) router.post(`/admin/returns/${r.id}/reject`, { note }, { preserveScroll: true })
        }}>{t('Turn down')}</Button>
      </div>
    </form>
  )
}

/** The return courier's bill: we pay it, and the reports take it off what we kept. */
function CourierCost({ r }) {
  const { t, taka } = useT()
  const [open, setOpen] = useState(false)
  const form = useForm({ courier_cost: r.courier_cost })
  if (!open) {
    return (
      <p className='mt-2 text-sm'>
        {r.courier_cost !== null ? t('Return courier: :amount (paid by us)', { amount: taka(r.courier_cost) }) : t('Return courier cost not entered yet')}{' '}
        {!r.own && <Button size='small' type='link' className='!px-1' onClick={() => setOpen(true)}>{r.courier_cost !== null ? t('Change') : t('Add')}</Button>}
      </p>
    )
  }
  return (
    <form className='mt-2 space-y-1' onSubmit={(e) => { e.preventDefault(); form.post(`/admin/returns/${r.id}/courier-cost`, { preserveScroll: true, onSuccess: () => setOpen(false) }) }}>
      <div className='flex flex-wrap items-center gap-2'>
        <InputNumber min={0} max={100000} addonBefore='৳' className='w-40' value={form.data.courier_cost} onChange={(v) => form.setData('courier_cost', v)} aria-label={t('Return courier cost')} />
        <Button htmlType='submit' type='primary' loading={form.processing}>{t('Save')}</Button>
        <Button onClick={() => setOpen(false)}>{t('Back')}</Button>
      </div>
      <InputError message={form.errors.courier_cost || form.errors.return} />
    </form>
  )
}

function ReturnCard({ r, canRefund }) {
  const { t, taka, date } = useT()
  const [label, tone] = RETURN_STATUS[r.status] ?? [r.status, 'neutral']
  return (
    <Card size='small' className='mb-3'>
      <div className='flex flex-wrap items-center gap-2'>
        <strong>{r.title}</strong>
        <Tag color={TONE[tone]}>{t(label)}</Tag>
        <span className='ml-auto text-xs text-ink-muted'>{date(r.at)}</span>
      </div>
      <p className='mt-1 text-sm'>
        <Link href={`/admin/orders/${r.order.id}`} className='font-mono hover:underline'>{r.order.number}</Link>
        {' · '}{r.customer}{r.artist && ` · ${t('Artist')}: ${r.artist}`}
      </p>
      <div className='mt-2 rounded bg-paper-100 p-2 text-sm'>
        <p className='font-medium'>{t(RETURN_REASONS[r.reason] ?? r.reason)}</p>
        <p className='mt-1 whitespace-pre-line break-words'>{r.details}</p>
        {r.photos.length > 0 && (
          <Image.PreviewGroup>
            <div className='mt-2 flex flex-wrap gap-2'>
              {r.photos.map((src) => <Image key={src} src={src} width={72} height={72} className='rounded object-cover' alt={t('Photo from the customer')} />)}
            </div>
          </Image.PreviewGroup>
        )}
      </div>
      {r.amount !== null && <p className='mt-2 text-sm'>{t('Refund: :amount', { amount: taka(r.amount) })}{r.status === 'approved' && ` · ${t('Waiting for the artwork to come back')}`}</p>}
      {r.note && <p className='mt-1 text-sm text-ink-muted'>{t('Note: :note', { note: r.note })}</p>}
      {r.reference && <p className='mt-1 text-sm'>{t('Transaction ID: :reference', { reference: r.reference })}</p>}
      {r.received_at && ['received', 'refunded'].includes(r.status) && <CourierCost r={r} />}
      {r.own ? (
        ['requested', 'approved', 'received'].includes(r.status) && <Alert className='mt-3' type='info' showIcon message={t('This is your own order. Ask another team member to handle it.')} />
      ) : (
        <div className='mt-3'>
          {r.status === 'requested' && <Decide r={r} />}
          {r.status === 'approved' && <Received r={r} />}
          {r.status === 'received' && (canRefund ? (
            <div className='space-y-2'>
              <Breakdown q={r.quote} />
              {r.amount > r.quote.max && <Alert type='warning' showIcon message={t('The agreed :agreed is more than can be refunded. Send :max or less, and correct the amount below.', { agreed: taka(r.amount), max: taka(r.quote.max) })} />}
              <p className='text-sm'>{t('Send it back to')} <FullNumber url={`/admin/returns/${r.id}/number`} masked={r.to} /></p>
              <Refund action={`/admin/returns/${r.id}/refund`} amountMax={r.quote.max} initial={Math.min(r.amount, r.quote.max)} withAmount />
            </div>
          ) : <p className='text-xs text-ink-muted'>{t('A team member who handles payouts sends the refund.')}</p>)}
        </div>
      )}
    </Card>
  )
}

function ParcelCard({ p, canRefund }) {
  const { t, taka } = useT()
  return (
    <Card size='small' className='mb-3'>
      <div className='flex flex-wrap items-center gap-2'>
        <strong className='text-lg tabular-nums'>{taka(p.total)}</strong>
        <Link href={`/admin/orders/${p.order.id}`} className='font-mono hover:underline'>{p.order.number}</Link>
        {p.artist && <span className='text-sm text-ink-muted'>{t('Artist')}: {p.artist}</span>}
      </div>
      {p.reason && <p className='mt-1 text-sm text-ink-muted'>{t('Cancelled: :reason', { reason: p.reason })}</p>}
      {p.own ? <Alert className='mt-3' type='info' showIcon message={t('This is your own order. Ask another team member to handle it.')} /> : canRefund && (
        <div className='mt-3 space-y-2'>
          <p className='text-sm'>{t('Send it back to')} {p.to ? <FullNumber url={`/admin/returns/parcels/${p.id}/number`} masked={p.to} /> : t('the way the customer paid')}{p.bank_id && <> · {t('Number in the SSLCommerz panel')}: <span className='select-all font-mono'>{p.bank_id}</span></>}</p>
          <Refund action={`/admin/returns/parcels/${p.id}/refund`} amountMax={p.total} withAmount />
        </div>
      )}
    </Card>
  )
}

function Pages({ page }) {
  if (!(page?.links?.length > 3)) return null
  return (
    <div className='mt-4 flex flex-wrap gap-2'>
      {page.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
    </div>
  )
}

export default function Returns({ tab, counts, canRefund, returns, cancelledParcels }) {
  const { t, n } = useT()
  const list = tab === 'cancelled' ? cancelledParcels?.data ?? [] : returns?.data ?? []
  return (
    <div className='max-w-4xl'>
      <Head title={t('Returns and refunds')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Returns and refunds')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('While a return is open, the artist’s money for that sale is held. Turning it down releases the money; a refund takes the artist’s share out and gives back our commission on it.')}</p>
      <Segmented className='mb-4' value={tab} onChange={(v) => router.get('/admin/returns', v === 'open' ? {} : { tab: v }, { preserveState: true })}
        options={[
          { value: 'open', label: `${t('Open returns')} (${n(counts.open)})` },
          { value: 'cancelled', label: `${t('Cancelled after payment')} (${n(counts.cancelled)})` },
          { value: 'closed', label: t('Closed') },
        ]} />
      {list.length === 0 ? <Card><Empty description={t('Nothing here.')} /></Card>
        : tab === 'cancelled' ? list.map((p) => <ParcelCard key={p.id} p={p} canRefund={canRefund} />)
          : list.map((r) => <ReturnCard key={r.id} r={r} canRefund={canRefund} />)}
      <Pages page={tab === 'cancelled' ? cancelledParcels : returns} />
    </div>
  )
}
