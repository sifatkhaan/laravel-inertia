import { Head, useForm, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Col, InputNumber, Row } from 'antd'
import { useT } from '../../../lib/i18n'

/** The smallest withdrawal, and the advance on custom artworks. */
export default function MoneyRules({ settings }) {
  const { t } = useT()
  const { flash } = usePage().props
  const { data, setData, put, processing, errors, isDirty } = useForm(settings)
  const field = (key, label, hint, props) => (
    <label className='block'>
      <span className='mb-1 block text-sm text-ink-muted'>{label}</span>
      <InputNumber className='w-full' value={data[key]} onChange={(v) => setData(key, v)} status={errors[key] && 'error'} {...props} />
      {errors[key] ? <span className='mt-1 block text-sm text-danger-text'>{errors[key]}</span> : <span className='mt-1 block text-xs text-ink-muted'>{hint}</span>}
    </label>
  )
  return (
    <div className='max-w-3xl'>
      <Head title={t('Withdrawals and advances')} />
      <h1 className='mb-1 text-3xl font-semibold'>{t('Withdrawals and advances')}</h1>
      <p className='mb-6 text-ink-muted'>{t('Changes apply from now on; requests already made keep their amounts.')}</p>
      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}
      <form onSubmit={(e) => { e.preventDefault(); put('/admin/settings/money-rules', { preserveScroll: true }) }}>
        <Card className='mb-6'>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12}>{field('payout_minimum', t('Smallest withdrawal (৳)'), t('Artists can ask for their money from this amount. 100 to 100,000.'), { min: 100, max: 100000, step: 100 })}</Col>
            <Col xs={24} sm={12}>{field('deposit_percent', t('Advance on custom artworks (%)'), t('Paid when the customer accepts the price. 0 turns it off. The e-commerce rules allow up to 10% without an escrow service.'), { min: 0, max: 50 })}</Col>
          </Row>
        </Card>
        <Button type='primary' htmlType='submit' loading={processing} disabled={!isDirty}>{t('Save')}</Button>
      </form>
    </div>
  )
}
