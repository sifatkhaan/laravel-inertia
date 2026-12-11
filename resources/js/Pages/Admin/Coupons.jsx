import { Head, router, useForm, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Col, Input, InputNumber, Pagination, Row, Segmented, Select, Switch, Table, Tag } from 'antd'
import { useT } from '../../lib/i18n'

const TYPE_LABELS = { percent: 'Percent off', fixed: 'Amount off', free: 'Free (100% off)' }

function Field({ label, hint, error, children }) {
  return (
    <label className='block'>
      <span className='mb-1 block text-sm text-ink-muted'>{label}</span>
      {children}
      {error ? <span className='mt-1 block text-sm text-danger-text'>{error}</span>
        : hint && <span className='mt-1 block text-xs text-ink-muted'>{hint}</span>}
    </label>
  )
}

export default function Coupons({ coupons, fee, types, scope = 'registration' }) {
  const forOrders = scope === 'order'
  const { t, n, taka, locale } = useT()
  const { flash } = usePage().props
  const { data, setData, post, processing, errors, reset } = useForm({
    scope, code: '', type: 'percent', value: null, max_discount: null, min_amount: null,
    usage_limit: null, per_user_limit: 1, email: '', starts_at: '', ends_at: '',
  })
  const when = (iso) => iso ? new Date(iso).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' }) : '—'

  const submit = (e) => {
    e.preventDefault()
    post('/admin/coupons', { preserveScroll: true, onSuccess: () => reset() })
  }
  const toggle = (coupon) => router.patch(`/admin/coupons/${coupon.id}/active`, {}, { preserveScroll: true })

  const discountText = (c) => c.type === 'free' ? t('Free')
    : c.type === 'percent' ? `${n(c.value)}%${c.max_discount ? ` (${t('up to :amount', { amount: taka(c.max_discount) })})` : ''}`
      : taka(c.value)

  const columns = [
    { title: t('Code'), dataIndex: 'code', render: (code) => <span className='font-mono font-medium'>{code}</span> },
    { title: t('Discount'), key: 'discount', render: (_, c) => discountText(c) },
    forOrders && { title: t('Smallest order'), dataIndex: 'min_amount', render: (v) => v ? taka(v) : <span className='text-ink-muted'>—</span> },
    { title: t('Used'), key: 'used', render: (_, c) => c.usage_limit ? `${n(c.used_count)} / ${n(c.usage_limit)}` : n(c.used_count) },
    { title: t('Only for'), dataIndex: 'user', render: (user) => user ? <span title={user.email}>{user.name}</span> : <span className='text-ink-muted'>{t('Anyone')}</span> },
    { title: t('Valid'), key: 'valid', render: (_, c) => (
      <div className='whitespace-nowrap text-sm'>
        <div>{t('From')}: {when(c.starts_at)}</div>
        <div>{t('Until')}: {when(c.ends_at)}</div>
      </div>
    ) },
    { title: t('On'), key: 'active', render: (_, c) => (
      <div className='flex items-center gap-2'>
        <Switch checked={c.is_active} onChange={() => toggle(c)} aria-label={t('Coupon :code is on', { code: c.code })} />
        {c.expired && <Tag color='orange'>{t('Expired')}</Tag>}
      </div>
    ) },
  ].filter(Boolean)

  return (
    <div>
      <Head title={t('Coupons')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Coupons')}</h1>
        <p className='mt-1 text-ink-muted'>{forOrders
          ? t('Discounts for customers on the price of artworks (not delivery). We pay the discount: artists still get their full share. A coupon counts as used when the order is placed, and comes back if the order is cancelled.')
          : t('Discounts on the artist registration fee (now :fee). A coupon counts as used when the artist sends the application.', { fee: taka(fee) })}</p>
      </div>
      <Segmented className='mb-4' value={scope} onChange={(v) => router.get('/admin/coupons', v === 'order' ? { scope: 'order' } : {})}
        options={[{ value: 'registration', label: t('Artist registration') }, { value: 'order', label: t('Customer orders') }]} />

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}

      <Card title={t('New coupon')} className='mb-6'>
        <form onSubmit={submit} noValidate>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12} lg={6}>
              <Field label={t('Code')} hint={t('Letters, digits and dashes, like ARTIST50.')} error={errors.code}>
                <Input value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} maxLength={40}
                  className='font-mono' status={errors.code && 'error'} autoComplete='off' />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={6}>
              <Field label={t('Type')} error={errors.type}>
                <Select className='w-full' value={data.type} onChange={(value) => setData('type', value)}
                  options={types.map((type) => ({ value: type, label: t(TYPE_LABELS[type]) }))} />
              </Field>
            </Col>
            {data.type !== 'free' && (
              <Col xs={24} sm={12} lg={6}>
                <Field label={data.type === 'percent' ? t('Percent off') : t('Amount off (৳)')} error={errors.value}>
                  <InputNumber className='w-full' min={1} max={data.type === 'percent' ? 100 : (forOrders ? undefined : fee)} value={data.value}
                    onChange={(value) => setData('value', value)} status={errors.value && 'error'} />
                </Field>
              </Col>
            )}
            {data.type === 'percent' && (
              <Col xs={24} sm={12} lg={6}>
                <Field label={t('Most it can take off (৳)')} hint={t('Optional.')} error={errors.max_discount}>
                  <InputNumber className='w-full' min={1} value={data.max_discount} onChange={(value) => setData('max_discount', value)} />
                </Field>
              </Col>
            )}
            {forOrders && (
              <Col xs={24} sm={12} lg={6}>
                <Field label={t('Smallest order (৳)')} hint={t('Artworks’ price, before delivery. Optional.')} error={errors.min_amount}>
                  <InputNumber className='w-full' min={1} value={data.min_amount} onChange={(value) => setData('min_amount', value)} />
                </Field>
              </Col>
            )}
            {forOrders && (
              <Col xs={24} sm={12} lg={6}>
                <Field label={t('Times each person can use it')} hint={t('Empty: no limit.')} error={errors.per_user_limit}>
                  <InputNumber className='w-full' min={1} max={100} value={data.per_user_limit} onChange={(value) => setData('per_user_limit', value)} />
                </Field>
              </Col>
            )}
            <Col xs={24} sm={12} lg={6}>
              <Field label={forOrders ? t('How many times in all') : t('How many artists can use it')} hint={t('Empty: no limit.')} error={errors.usage_limit}>
                <InputNumber className='w-full' min={1} value={data.usage_limit} onChange={(value) => setData('usage_limit', value)} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={6}>
              <Field label={t('Only for this account (email)')} hint={t('Empty: anyone with the code.')} error={errors.email}>
                <Input type='email' value={data.email} onChange={(e) => setData('email', e.target.value)} status={errors.email && 'error'} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={6}>
              <Field label={t('Starts')} hint={t('Empty: right away.')} error={errors.starts_at}>
                <Input type='datetime-local' value={data.starts_at} onChange={(e) => setData('starts_at', e.target.value)} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={6}>
              <Field label={t('Ends')} hint={t('Empty: never.')} error={errors.ends_at}>
                <Input type='datetime-local' value={data.ends_at} onChange={(e) => setData('ends_at', e.target.value)} status={errors.ends_at && 'error'} />
              </Field>
            </Col>
          </Row>
          <div className='mt-5'>
            <Button type='primary' htmlType='submit' loading={processing}>{t('Create coupon')}</Button>
          </div>
        </form>
      </Card>

      <Table columns={columns} rowKey='id' dataSource={coupons.data} pagination={false} scroll={{ x: 'max-content' }}
        locale={{ emptyText: t('No coupons yet.') }} />
      {coupons.last_page > 1 && (
        <div className='mt-5 flex justify-end'>
          <Pagination current={coupons.current_page} total={coupons.total} pageSize={coupons.per_page} showSizeChanger={false}
            showLessItems onChange={(page) => router.get('/admin/coupons', { page }, { preserveState: true })} />
        </div>
      )}
    </div>
  )
}
