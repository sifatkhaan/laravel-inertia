import { Head, useForm, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Col, InputNumber, Row } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { useT } from '../../../lib/i18n'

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

export default function CommissionSettings({ settings, examples, maxTiers }) {
  const { t, n, taka } = useT()
  const { flash } = usePage().props
  const { data, setData, put, processing, errors, isDirty } = useForm(settings)

  const submit = (e) => {
    e.preventDefault()
    put('/admin/settings/commission', { preserveScroll: true })
  }
  const setTier = (i, key, value) => setData('tiers', data.tiers.map((tier, j) => j === i ? { ...tier, [key]: value } : tier))
  const addTier = () => {
    const last = data.tiers[data.tiers.length - 1]
    setData('tiers', [...data.tiers, { above: last ? last.above * 2 : 100000, rate: last ? Math.max(1, last.rate - 2) : 10 }])
  }
  const removeTier = (i) => setData('tiers', data.tiers.filter((_, j) => j !== i))

  return (
    <div>
      <Head title={t('Commission rules')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Commission rules')}</h1>
        <p className='mt-1 text-ink-muted'>{t('These rules are written into the Artist Agreement. When you change them, every artist is asked to accept the new agreement.')}</p>
      </div>

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}

      <form onSubmit={submit} noValidate>
        <Card title={t('Rates')} className='mb-6'>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Minimum rate (%)')} hint={t('No artist can be given a lower rate.')} error={errors.minimum_rate}>
                <InputNumber className='w-full' min={5} max={50} step={0.5} value={data.minimum_rate}
                  onChange={(value) => setData('minimum_rate', value)} status={errors.minimum_rate && 'error'} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Default rate (%)')} hint={t('For artists without an agreed rate.')} error={errors.default_rate}>
                <InputNumber className='w-full' min={5} max={50} step={0.5} value={data.default_rate}
                  onChange={(value) => setData('default_rate', value)} status={errors.default_rate && 'error'} />
              </Field>
            </Col>
          </Row>
        </Card>

        <Card title={t('Expensive work')} className='mb-6'>
          <p className='mb-4 text-sm text-ink-muted'>
            {t('The part of a price above an amount is charged at a lower rate. The artist\'s own rate applies below the first amount.')}
          </p>
          {errors.tiers && <Alert type='error' showIcon className='mb-4' message={errors.tiers} />}
          <div className='space-y-3'>
            {data.tiers.map((tier, i) => (
              <div key={i} className='flex flex-wrap items-end gap-3 rounded-md border border-paper-300 p-3'>
                <div className='min-w-[10rem] flex-1'>
                  <Field label={t('Part of the price above (৳)')} error={errors[`tiers.${i}.above`]}>
                    <InputNumber className='w-full' min={1000} max={100000000} step={10000} value={tier.above}
                      onChange={(value) => setTier(i, 'above', value)} status={errors[`tiers.${i}.above`] && 'error'} />
                  </Field>
                </div>
                <div className='min-w-[8rem] flex-1'>
                  <Field label={t('Rate (%)')} error={errors[`tiers.${i}.rate`]}>
                    <InputNumber className='w-full' min={1} max={50} step={0.5} value={tier.rate}
                      onChange={(value) => setTier(i, 'rate', value)} status={errors[`tiers.${i}.rate`] && 'error'} />
                  </Field>
                </div>
                <Button danger icon={<DeleteOutlined />} onClick={() => removeTier(i)} aria-label={t('Remove this band')} />
              </div>
            ))}
          </div>
          {data.tiers.length < maxTiers && (
            <Button className='mt-3' icon={<PlusOutlined />} onClick={addTier}>{t('Add a band')}</Button>
          )}

          <div className='mt-6 max-w-sm'>
            <Field label={t('Most commission on one artwork (৳)')} hint={t('Leave empty for no limit.')} error={errors.max_per_item}>
              <InputNumber className='w-full' min={100} max={10000000} step={1000} value={data.max_per_item}
                onChange={(value) => setData('max_per_item', value)} status={errors.max_per_item && 'error'} />
            </Field>
          </div>
        </Card>

        <Card title={t('Sales outside the platform')} className='mb-6'>
          <div className='max-w-sm'>
            <Field label={t('Months a buyer must be served only through Borno Bilash')} error={errors.lock_months}>
              <InputNumber className='w-full' min={1} max={36} value={data.lock_months}
                onChange={(value) => setData('lock_months', value)} status={errors.lock_months && 'error'} />
            </Field>
          </div>
        </Card>

        <div className='mb-8 flex justify-end'>
          <Button type='primary' htmlType='submit' loading={processing} disabled={!isDirty}>{t('Save rules')}</Button>
        </div>
      </form>

      <Card title={t('Examples with the default rate (saved rules)')}>
        <div className='overflow-x-auto'>
          <table className='w-full text-sm'>
            <thead>
              <tr className='border-b border-paper-300 text-left text-ink-muted'>
                <th scope='col' className='py-2 pr-3 font-medium'>{t('Price')}</th>
                <th scope='col' className='py-2 pr-3 text-right font-medium'>{t('Commission')}</th>
                <th scope='col' className='py-2 text-right font-medium'>{t('Artist gets')}</th>
              </tr>
            </thead>
            <tbody>
              {examples.map((row) => (
                <tr key={row.price} className='border-b border-paper-200 last:border-0'>
                  <td className='whitespace-nowrap py-2 pr-3'>{taka(row.price)}</td>
                  <td className='py-2 pr-3 text-right'>{taka(row.commission)}<span className='block text-xs text-ink-muted'>{n(row.rate)}%{row.capped ? ` · ${t('limit')}` : ''}</span></td>
                  <td className='py-2 text-right font-semibold'>{taka(row.earning)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  )
}
