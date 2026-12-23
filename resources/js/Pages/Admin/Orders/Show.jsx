import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { Alert, Button, Card, Col, Descriptions, Input, InputNumber, Modal, Popconfirm, Row, Tag, Timeline } from 'antd'
import { ArrowLeftOutlined, CheckOutlined, CloseOutlined, KeyOutlined, SafetyOutlined } from '@ant-design/icons'
import { useT } from '../../../lib/i18n'
import { METHODS, ORDER_STATUS, PAYMENT_STATUS, paymentLabel } from './Index'

const SHIPMENT_STATUS = {
  pending: ['Waiting for the artist', 'gold'], confirmed: ['Artist confirmed', 'blue'], packed: ['Packed', 'blue'],
  picked_up: ['Picked up', 'cyan'], in_transit: ['On the way', 'cyan'], out_for_delivery: ['Out for delivery', 'cyan'],
  delivered: ['Delivered', 'green'], completed: ['Completed', 'green'], cancelled: ['Cancelled', 'red'],
  delivery_failed: ['Delivery failed', 'volcano'],
}
const COURIERS = { pathao: 'Pathao', steadfast: 'Steadfast', other: 'Other courier', artist: 'The artist, by hand', platform: 'Our team, by hand' }
const TIERS = { secured: ['Secured delivery', 'gold'], white_glove: ['Hand delivery', 'purple'] }

/** Valuable parcels (step 3.8): the customer's code is needed to mark them delivered. */
function CodeModal({ open, url, triesLeft, onClose }) {
  const { t, n } = useT()
  const form = useForm({ code: '' })
  return (
    <Modal open={open} title={t('Delivered: enter the customer\'s code')} okText={t('Delivered')} cancelText={t('Cancel')}
      okButtonProps={{ loading: form.processing, disabled: form.data.code.length !== 6 }}
      onCancel={onClose} onOk={() => form.post(url, { preserveScroll: true, onSuccess: () => { form.reset(); onClose() } })}>
      <p className='mb-3 text-sm text-ink-muted'>{t('The customer gives this code to the delivery person only after checking the artwork. Ask the courier or the artist for it.')}</p>
      <Input inputMode='numeric' maxLength={6} autoComplete='off' className='font-mono tracking-widest' style={{ maxWidth: 160 }}
        value={form.data.code} onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, ''))} status={form.errors.code && 'error'} />
      {form.errors.code && <span className='mt-1 block text-sm text-danger-text'>{form.errors.code}</span>}
      <p className='mt-2 text-xs text-ink-muted'>{t(':count tries left', { count: n(triesLeft) })}</p>
    </Modal>
  )
}

function Secured({ s, base, canAct }) {
  const { t, taka, date } = useT()
  const form = useForm({ insurance_reference: s.insurance_reference ?? '' })
  return (
    <div className='mt-3 rounded border border-paper-300 bg-paper-50 p-3 text-sm'>
      <p className='flex flex-wrap items-center gap-2'>
        <SafetyOutlined aria-hidden /> <Tag color={TIERS[s.tier][1]}>{t(TIERS[s.tier][0])}</Tag>
        <span className='text-ink-muted'>{t('Insurance :amount', { amount: taka(s.insurance_fee) })}</span>
        {s.handover_at && <span className='text-ink-muted'>· {t('Handover :date', { date: date(s.handover_at) })}</span>}
      </p>
      {s.condition_photos.length > 0 && (
        <div className='mt-2 flex flex-wrap gap-2' aria-label={t('Condition photos')}>
          {s.condition_photos.map((src) => <a key={src} href={src} target='_blank' rel='noreferrer'><img src={src} alt={t('Condition photos')} className='h-16 w-16 rounded object-cover' /></a>)}
        </div>
      )}
      <form className='mt-2 flex flex-wrap items-center gap-2' onSubmit={(e) => { e.preventDefault(); form.post(`${base}/shipments/${s.id}/insurance`, { preserveScroll: true }) }}>
        <Input size='small' style={{ maxWidth: 220 }} maxLength={100} placeholder={t('Insurance policy number')} disabled={!canAct}
          value={form.data.insurance_reference} onChange={(e) => form.setData('insurance_reference', e.target.value)} status={form.errors.insurance_reference && 'error'} />
        {canAct && <Button size='small' htmlType='submit' loading={form.processing}>{t('Save')}</Button>}
        {form.errors.insurance_reference && <span className='w-full text-sm text-danger-text'>{form.errors.insurance_reference}</span>}
      </form>
      <p className='mt-2 text-xs text-ink-muted'>
        {s.handover_verified_at ? t('Handed over with the customer\'s code on :date.', { date: date(s.handover_verified_at) })
          : s.code_waiting ? t('The customer has a handover code.') : null}
        {s.customer_confirmed_at && ` ${t('The customer confirmed it arrived in good condition.')}`}
      </p>
    </div>
  )
}
const HELD = {
  risk: 'SSLCommerz marked this payment as risky. Call the customer and check the name and address before you accept it. The order waits until then.',
  twice: 'The customer paid twice. Send this one back in the SSLCommerz panel, then write the refund number here.',
  amount: 'The amount that arrived is not the amount we asked for. Send it back in the SSLCommerz panel, then write the refund number here.',
}

/** Online money that needs a person (step 6.2). */
function HeldPayment({ p, base, canAct, onRefuse }) {
  const { t, taka } = useT()
  const accept = useForm({})
  const back = useForm({ payment: p.id, reference: '' })
  return (
    <Card title={t('An online payment needs you')} className='mb-6 border-amber-300'>
      <p className='mb-2 text-sm'>{t(HELD[p.issue] ?? 'This payment needs a decision.')}</p>
      <p className='mb-4 text-sm text-ink-muted'>{t('Arrived')}: <strong>{taka(Number(p.arrived ?? p.amount))}</strong>{p.via && ` · ${p.via}`}{p.bank_id && <> · <span className='select-all font-mono'>{p.bank_id}</span></>}</p>
      {canAct && p.issue === 'risk' && (
        <div className='flex flex-wrap gap-3'>
          <Popconfirm title={t('Accept this payment?')} description={t('The artists will be asked to send the order.')} okText={t('Yes')} cancelText={t('No')}
            onConfirm={() => accept.post(`${base}/payment/held/accept`, { preserveScroll: true })}>
            <Button type='primary' icon={<CheckOutlined />} loading={accept.processing}>{t('Accept')}</Button>
          </Popconfirm>
          <Button danger icon={<CloseOutlined />} onClick={onRefuse}>{t('Refuse and refund')}</Button>
        </div>
      )}
      {canAct && p.issue !== 'risk' && (
        <form className='flex flex-wrap items-start gap-2' onSubmit={(e) => { e.preventDefault(); back.post(`${base}/payment/held/sent-back`, { preserveScroll: true }) }}>
          <Input style={{ maxWidth: 260 }} maxLength={60} placeholder={t('Refund number from SSLCommerz')} value={back.data.reference}
            onChange={(e) => back.setData('reference', e.target.value)} status={back.errors.reference && 'error'} />
          <Button htmlType='submit' type='primary' loading={back.processing} disabled={!back.data.reference}>{t('Sent back')}</Button>
          {back.errors.reference && <span className='w-full text-sm text-danger-text'>{back.errors.reference}</span>}
        </form>
      )}
    </Card>
  )
}

const PAY_ROW = { initiated: ['Waiting to be checked', 'gold'], success: ['Received', 'green'], failed: ['Not found', 'red'], cancelled: ['Cancelled', 'default'], refunded: ['Refunded', 'purple'], review: ['Needs a decision', 'volcano'] }
const ONLINE_ROW = { initiated: ['Not finished', 'gold'], failed: ['Did not go through', 'red'] }

const payRow = (p) => (p.gateway === 'sslcommerz' && ONLINE_ROW[p.status]) || PAY_ROW[p.status]

function ReasonModal({ open, title, okText, url, hint, onClose }) {
  const { t } = useT()
  const form = useForm({ reason: '' })
  return (
    <Modal open={open} title={title} okText={okText} cancelText={t('Cancel')} okButtonProps={{ danger: true, loading: form.processing }}
      onCancel={onClose} onOk={() => form.post(url, { preserveScroll: true, onSuccess: () => { form.reset(); onClose() } })}>
      {hint && <p className='mb-3 text-sm text-ink-muted'>{hint}</p>}
      <Input.TextArea rows={4} maxLength={500} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)}
        status={form.errors.reason && 'error'} placeholder={t('Reason (the customer may be told this)')} />
      {form.errors.reason && <span className='mt-1 block text-sm text-danger-text'>{form.errors.reason}</span>}
    </Modal>
  )
}

export default function OrderShow({ order, demoNumbers, ownOrder, canVerify }) {
  const { t, n, taka, date } = useT()
  const { flash, errors } = usePage().props
  const [modal, setModal] = useState(null)
  const base = `/admin/orders/${order.id}`
  const payment = order.payments[0]
  const manual = ['manual_bkash', 'manual_nagad'].includes(order.payment_method)
  const held = order.payments.filter((p) => p.status === 'review')
  const pending = order.status === 'pending'
  const waitingPayment = manual && pending && payment?.status === 'initiated'
  const canCancel = ['pending', 'processing'].includes(order.status) && order.payment_status !== 'paid'
    && order.shipments.every((s) => ['pending', 'confirmed', 'cancelled'].includes(s.status))
  const verify = useForm({ amount: null })
  const confirm = useForm({ note: '' })
  const a = order.address

  return (
    <div>
      <Head title={`${t('Order')} ${order.number}`} />
      <Link href='/admin/orders' className='mb-3 inline-flex items-center gap-1 text-sm text-ink-muted'><ArrowLeftOutlined /> {t('Orders')}</Link>
      <div className='mb-6 flex flex-wrap items-center gap-3'>
        <h1 className='font-mono text-2xl font-semibold sm:text-3xl'>{order.number}</h1>
        <Tag color={ORDER_STATUS[order.status]?.[1]}>{t(ORDER_STATUS[order.status]?.[0] ?? order.status)}</Tag>
        <Tag color={PAYMENT_STATUS[order.payment_status]?.[1]}>{t(paymentLabel(order))}</Tag>
        <span className='text-sm text-ink-muted'>{order.placed_at && date(order.placed_at)}</span>
      </div>

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}
      {(errors.order || errors.amount || errors.shipment || errors.reason) && <Alert type='error' showIcon className='mb-4' message={errors.order || errors.amount || errors.shipment || errors.reason} />}
      {ownOrder && <Alert type='info' showIcon className='mb-4' message={t('This is your own order, so another team member has to handle it.')} />}

      {held.map((p) => <HeldPayment key={p.id} p={p} base={base} canAct={!ownOrder && canVerify} onRefuse={() => setModal('refuse')} />)}

      {!ownOrder && waitingPayment && canVerify && (
        <Card title={t('Check the :name payment', { name: METHODS[order.payment_method] })} className='mb-6 border-amber-300'>
          {demoNumbers.includes(order.payment_method) && (
            <Alert type='warning' showIcon className='mb-4' message={t('This was paid to the demo number, so no money can have arrived. It is a test order.')} />
          )}
          <ol className='mb-4 list-decimal space-y-1 pl-5 text-sm'>
            <li>{t('Open the :name merchant statement (app or website).', { name: METHODS[order.payment_method] })}</li>
            <li>{t('Find the Transaction ID')} <strong className='select-all font-mono'>{payment.transaction_id}</strong>, {t('sent from')} <strong className='font-mono'>{payment.sender_number}</strong>.</li>
            <li>{t('Type the amount that actually arrived. It must be exactly :amount.', { amount: taka(payment.amount) })}</li>
          </ol>
          <div className='flex flex-wrap items-start gap-3'>
            <InputNumber className='w-48' min={0} placeholder={t('Amount received')} value={verify.data.amount}
              onChange={(v) => verify.setData('amount', v)} status={verify.errors.amount && 'error'} />
            <Popconfirm title={t('Mark this payment as received?')} description={t('The artists will be asked to send the order.')}
              okText={t('Yes')} cancelText={t('No')} onConfirm={() => verify.post(`${base}/payment/verify`, { preserveScroll: true })}>
              <Button type='primary' icon={<CheckOutlined />} loading={verify.processing}>{t('Payment received')}</Button>
            </Popconfirm>
            <Button danger icon={<CloseOutlined />} onClick={() => setModal('reject')}>{t('Not found')}</Button>
          </div>
          {verify.errors.amount && <p className='mt-2 text-sm text-danger-text'>{verify.errors.amount}</p>}
        </Card>
      )}
      {!ownOrder && waitingPayment && !canVerify && (
        <Alert type='info' showIcon className='mb-4' message={t('Waiting for someone who can check payments.')} />
      )}

      {!ownOrder && order.payment_method === 'cod' && pending && (
        <Card title={t('Confirm this cash-on-delivery order')} className='mb-6 border-sky-300'>
          <p className='mb-3 text-sm text-ink-muted'>{t('Call the customer to check the order and address, then confirm. The artists are then asked to send it.')}</p>
          <div className='flex flex-col gap-3 sm:flex-row'>
            <Input className='sm:max-w-md' maxLength={500} placeholder={t('Note (optional), e.g. “Called, confirmed”')}
              value={confirm.data.note} onChange={(e) => confirm.setData('note', e.target.value)} />
            <Button type='primary' icon={<CheckOutlined />} loading={confirm.processing}
              onClick={() => confirm.post(`${base}/confirm`, { preserveScroll: true })}>{t('Confirm order')}</Button>
          </div>
        </Card>
      )}

      <Row gutter={[24, 24]}>
        <Col xs={24} xl={15}>
          {order.shipments.map((s, i) => (
            <Card key={i} className='mb-6'
              title={<span>{t('Parcel :number', { number: n(i + 1) })} · <span className='font-normal'>{s.artist}</span></span>}
              extra={<Tag color={SHIPMENT_STATUS[s.status]?.[1]}>{t(SHIPMENT_STATUS[s.status]?.[0] ?? s.status)}</Tag>}>
              <ul className='divide-y divide-paper-200'>
                {s.items.map((item, j) => (
                  <li key={j} className='flex items-center gap-3 py-3'>
                    {item.image_url && <img src={item.image_url} alt='' className='h-14 w-12 shrink-0 rounded object-cover' />}
                    <div className='min-w-0 flex-1 text-sm'>
                      {item.url ? <a href={item.url} target='_blank' rel='noreferrer' className='font-medium'>{item.title}</a> : <span className='font-medium'>{item.title}</span>}
                      <span className='block text-ink-muted'>
                        {taka(item.unit_price)} × {n(item.quantity)}{item.gift_wrap && ` · ${t('Gift wrap')}`}
                      </span>
                      <span className='block text-xs text-ink-muted'>
                        {t('Commission :amount · artist gets :earning', { amount: taka(item.commission_amount), earning: taka(item.artist_earning) })}
                      </span>
                    </div>
                    <span className='whitespace-nowrap font-medium'>{taka(item.line_total)}</span>
                  </li>
                ))}
              </ul>
              {s.tracking_number && (
                <p className='mt-2 text-sm'>
                  {t(COURIERS[s.courier] ?? s.courier)} · <span className='font-mono'>{s.tracking_number}</span>
                  {s.consignment_id && <span className='text-ink-muted'> · {s.consignment_id}</span>}
                  <span className='text-ink-muted'> · {t('Booked value :amount', { amount: taka(s.declared_value) })}</span>
                </p>
              )}
              {s.photos.length > 0 && (
                <div className='mt-2 flex flex-wrap gap-2' aria-label={t('Packing photos')}>
                  {s.photos.map((src) => <a key={src} href={src} target='_blank' rel='noreferrer'><img src={src} alt={t('Packing photos')} className='h-16 w-16 rounded object-cover' /></a>)}
                </div>
              )}
              {TIERS[s.tier] && <Secured s={s} base={base} canAct={!ownOrder} />}
              {s.cancel_reason && <p className='mt-2 text-sm text-danger-text'>{s.cancel_reason}</p>}
              {!ownOrder && order.status === 'processing' && ['picked_up', 'in_transit', 'out_for_delivery', 'delivery_failed'].includes(s.status) && (
                <div className='mt-3 flex flex-wrap gap-2'>
                  {s.tier === 'standard' ? (
                    <Popconfirm title={t('Has the courier delivered this parcel?')} okText={t('Yes')} cancelText={t('No')}
                      onConfirm={() => router.post(`${base}/shipments/${s.id}/delivered`, {}, { preserveScroll: true })}>
                      <Button size='small' type='primary' icon={<CheckOutlined />}>{t('Delivered')}</Button>
                    </Popconfirm>
                  ) : (
                    <>
                      <Button size='small' type='primary' icon={<KeyOutlined />} onClick={() => setModal({ kind: 'code', id: s.id })}>{t('Delivered')}</Button>
                      <Popconfirm title={t('Email the customer a new code? The old one stops working.')} okText={t('Yes')} cancelText={t('No')}
                        onConfirm={() => router.post(`${base}/shipments/${s.id}/code`, {}, { preserveScroll: true })}>
                        <Button size='small'>{t('Send a new code')}</Button>
                      </Popconfirm>
                    </>
                  )}
                  {s.status !== 'delivery_failed' && (
                    <Button size='small' danger icon={<CloseOutlined />} onClick={() => setModal({ kind: 'failed', id: s.id })}>{t('Not delivered')}</Button>
                  )}
                </div>
              )}
              <p className='mt-2 text-xs text-ink-muted'>
                {t('Delivery :fee', { fee: taka(s.shipping_fee) })}
                {s.is_fragile && ` · ${t('fragile')} +${taka(s.packaging_fee)}`}
                {s.status === 'pending' && s.confirm_by && ` · ${t('Artist should confirm by :date', { date: date(s.confirm_by) })}`}
              </p>
            </Card>
          ))}
          <Card>
            <Descriptions column={1} size='small'>
              <Descriptions.Item label={t('Subtotal')}>{taka(order.subtotal)}</Descriptions.Item>
              {order.discount_total > 0 && <Descriptions.Item label={t('Coupon')}>−{taka(order.discount_total)}{order.coupon_code && ` (${order.coupon_code})`} · {t('paid by us, not the artist')}</Descriptions.Item>}
              {order.gift_wrap_total > 0 && <Descriptions.Item label={t('Gift wrap')}>{taka(order.gift_wrap_total)}</Descriptions.Item>}
              <Descriptions.Item label={t('Delivery')}>{taka(order.shipping_total)}</Descriptions.Item>
              {order.insurance_total > 0 && <Descriptions.Item label={t('Transit insurance')}>{taka(order.insurance_total)}</Descriptions.Item>}
              <Descriptions.Item label={<strong>{t('Total')}</strong>}><strong>{taka(order.grand_total)}</strong></Descriptions.Item>
              {order.deposit_total > 0 && <Descriptions.Item label={t('Advance already paid')}>−{taka(order.deposit_total)}</Descriptions.Item>}
            </Descriptions>
          </Card>
        </Col>

        <Col xs={24} xl={9}>
          <Card title={t('Customer')} className='mb-6'>
            <p className='font-medium'>{order.customer.name}</p>
            <p className='text-sm text-ink-muted'>{order.customer.email}</p>
            <h3 className='mb-1 mt-4 text-sm font-semibold'>{t('Deliver to')}</h3>
            <p className='text-sm'>
              {a.recipient_name} · <a href={`tel:${a.phone}`}>{a.phone}</a><br />
              {a.address_line}<br />
              {[a.area, a.upazila, a.district_name, a.division_name].filter(Boolean).join(', ')}{a.postcode ? ` - ${a.postcode}` : ''}
            </p>
            {order.note && <p className='mt-3 rounded bg-paper-100 p-2 text-sm'>{t('Note')}: {order.note}</p>}
          </Card>

          <Card title={t('Payment')} className='mb-6'>
            {order.payments.length === 0 && <p className='text-sm text-ink-muted'>{t('The customer has not opened the payment page yet.')}</p>}
            {order.payments.map((p, i) => (
              <div key={i} className='mb-3 text-sm last:mb-0'>
                <div className='flex items-center justify-between gap-2'>
                  <span>{t(METHODS[p.gateway] ?? p.gateway)} · {taka(p.amount)}</span>
                  <Tag color={payRow(p)?.[1]}>{t(payRow(p)?.[0] ?? p.status)}</Tag>
                </div>
                {p.test && <Tag color='gold'>{t('Test payment, not real money')}</Tag>}
                {p.transaction_id && <p className='text-ink-muted'>{t('Transaction ID')}: <span className='font-mono'>{p.transaction_id}</span>{p.sender_number && ` · ${p.sender_number}`}</p>}
                {p.bank_id && <p className='text-ink-muted'>{p.via && `${p.via} · `}{t('Number in the SSLCommerz panel')}: <span className='select-all font-mono'>{p.bank_id}</span></p>}
                {p.fee > 0 && <p className='text-xs text-ink-muted'>{t('SSLCommerz kept :amount as its charge.', { amount: taka(p.fee) })}</p>}
                {p.verified_by && <p className='text-xs text-ink-muted'>{t('Checked by :name, :date', { name: p.verified_by, date: date(p.verified_at) })}</p>}
              </div>
            ))}
          </Card>

          <Card title={t('History')} className='mb-6'>
            <Timeline items={order.history.map((h) => ({
              color: h.to === 'cancelled' ? 'red' : h.to === 'processing' ? 'green' : 'blue',
              children: (
                <div className='text-sm'>
                  <span className='font-medium'>{t(ORDER_STATUS[h.to]?.[0] ?? h.to)}</span>
                  <span className='text-ink-muted'> · {h.at && date(h.at)}{h.by && ` · ${h.by}`}</span>
                  {h.note && <p className='text-ink-muted'>{h.note}</p>}
                </div>
              ),
            }))} />
          </Card>

          {!ownOrder && canCancel && <Button danger block onClick={() => setModal('cancel')}>{t('Cancel order')}</Button>}
        </Col>
      </Row>

      <ReasonModal open={modal === 'reject'} title={t('Payment not found')} okText={t('Cancel the order')} url={`${base}/payment/reject`}
        hint={t('The order is cancelled and the artworks go back on sale. Only do this after checking the statement carefully.')}
        onClose={() => setModal(null)} />
      <ReasonModal open={modal === 'refuse'} title={t('Refuse this payment')} okText={t('Refuse and refund')} url={`${base}/payment/held/refuse`}
        hint={t('The order is cancelled, the artworks go back on sale, and the money goes on the refund list.')} onClose={() => setModal(null)} />
      <ReasonModal open={modal === 'cancel'} title={t('Cancel order')} okText={t('Cancel the order')} url={`${base}/cancel`}
        hint={t('The artworks go back on sale.')} onClose={() => setModal(null)} />
      <CodeModal open={modal?.kind === 'code'} url={`${base}/shipments/${modal?.id}/delivered`} triesLeft={order.shipments.find((x) => x.id === modal?.id)?.code_tries_left ?? 0} onClose={() => setModal(null)} />
      <ReasonModal open={modal?.kind === 'failed'} title={t('Parcel not delivered')} okText={t('Save')} url={`${base}/shipments/${modal?.id}/failed`}
        hint={t('Write what the courier said (customer not found, refused, wrong address…). You can mark it delivered later.')} onClose={() => setModal(null)} />
    </div>
  )
}
