import { Head, useForm, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Col, Input, InputNumber, Row } from 'antd'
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

export default function PaymentSettings({ settings, demoNumber }) {
  const { t } = useT()
  const { flash } = usePage().props
  const { data, setData, put, processing, errors, isDirty } = useForm({
    bkash_number: settings.bkash_number ?? '',
    nagad_number: settings.nagad_number ?? '',
    cod_max_amount: settings.cod_max_amount,
    secured_min_amount: settings.secured_min_amount,
    white_glove_min_amount: settings.white_glove_min_amount,
    insurance_rate_percent: settings.insurance_rate_percent,
  })
  const demo = !settings.bkash_number || !settings.nagad_number

  const submit = (e) => {
    e.preventDefault()
    put('/admin/settings/payments', { preserveScroll: true })
  }

  return (
    <div>
      <Head title={t('Payment settings')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Payment settings')}</h1>
        <p className='mt-1 text-ink-muted'>{t('Customers send bKash or Nagad to these numbers and type the Transaction ID at checkout.')}</p>
      </div>

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}
      {demo && (
        <Alert type='warning' showIcon className='mb-4'
          message={t('Checkout shows the demo number :number (it can’t receive money) until you add the real number.', { number: demoNumber })} />
      )}

      <form onSubmit={submit} noValidate>
        <Card title={t('Where customers send money')} className='mb-6'>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('bKash merchant / personal number')} error={errors.bkash_number} hint={t('Leave empty to show the demo number.')}>
                <Input inputMode='tel' placeholder='01XXXXXXXXX' value={data.bkash_number} status={errors.bkash_number && 'error'}
                  onChange={(e) => setData('bkash_number', e.target.value)} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Nagad merchant / personal number')} error={errors.nagad_number} hint={t('Leave empty to show the demo number.')}>
                <Input inputMode='tel' placeholder='01XXXXXXXXX' value={data.nagad_number} status={errors.nagad_number && 'error'}
                  onChange={(e) => setData('nagad_number', e.target.value)} />
              </Field>
            </Col>
          </Row>
        </Card>

        <Card title={t('Cash on delivery')} className='mb-6'>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Largest order total for cash on delivery (৳)')} error={errors.cod_max_amount}
                hint={t('Bigger orders must be paid first. Leave empty for no limit.')}>
                <InputNumber className='w-full' min={0} max={10000000} step={1000} value={data.cod_max_amount}
                  onChange={(v) => setData('cod_max_amount', v)} status={errors.cod_max_amount && 'error'} />
              </Field>
            </Col>
          </Row>
        </Card>

        <Card title={t('Valuable artworks')} className='mb-6'>
          <p className='mb-4 text-sm text-ink-muted'>{t("Parcels worth more travel insured and are handed over only against the customer's code. They are never cash on delivery.")}</p>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Secured delivery from (৳)')} error={errors.secured_min_amount} hint={t("Courier's valuables service, insurance and a handover code.")}>
                <InputNumber className='w-full' min={1000} max={100000000} step={5000} value={data.secured_min_amount}
                  onChange={(v) => setData('secured_min_amount', v)} status={errors.secured_min_amount && 'error'} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Hand delivery from (৳)')} error={errors.white_glove_min_amount} hint={t('No courier: the artist or our team hands it over in person.')}>
                <InputNumber className='w-full' min={1000} max={100000000} step={10000} value={data.white_glove_min_amount}
                  onChange={(v) => setData('white_glove_min_amount', v)} status={errors.white_glove_min_amount && 'error'} />
              </Field>
            </Col>
            <Col xs={24} sm={12} lg={8}>
              <Field label={t('Transit insurance (% of the value)')} error={errors.insurance_rate_percent} hint={t('Added to the order as its own line.')}>
                <InputNumber className='w-full' min={0} max={10} step={0.1} value={data.insurance_rate_percent}
                  onChange={(v) => setData('insurance_rate_percent', v)} status={errors.insurance_rate_percent && 'error'} />
              </Field>
            </Col>
          </Row>
        </Card>

        <Button type='primary' htmlType='submit' size='large' loading={processing} disabled={!isDirty}>{t('Save payment settings')}</Button>
      </form>
    </div>
  )
}
