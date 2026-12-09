import { Head, useForm, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Col, InputNumber, Row, Select } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { useT } from '../../../lib/i18n'

const ZONES = [
  ['inside_dhaka', 'Inside Dhaka'],
  ['outside_dhaka', 'Outside Dhaka'],
]

function Bands({ zone, bands, setBands, error, maxBands }) {
  const { t } = useT()
  const set = (i, key, value) => setBands(bands.map((b, j) => (j === i ? { ...b, [key]: value } : b)))
  const add = () => {
    const limits = bands.map((b) => b.up_to).filter((v) => v !== null)
    const next = limits.length ? Math.max(...limits) + 1 : 1
    const open = bands.findIndex((b) => b.up_to === null)
    const copy = [...bands]
    copy.splice(open < 0 ? copy.length : open, 0, { up_to: next, fee: bands[open]?.fee ?? 100, fragile_surcharge: bands[open]?.fragile_surcharge ?? 0 })
    setBands(copy)
  }

  return (
    <div>
      <div className='mb-2 hidden grid-cols-[1fr_1fr_1fr_auto] gap-3 text-xs text-ink-muted sm:grid'>
        <span>{t('Weight up to (kg)')}</span><span>{t('Charge (৳)')}</span><span>{t('Fragile extra (৳)')}</span><span className='w-8' />
      </div>
      {bands.map((band, i) => (
        <div key={i} className='mb-3 grid grid-cols-2 gap-3 sm:grid-cols-[1fr_1fr_1fr_auto]'>
          <InputNumber className='col-span-2 w-full sm:col-span-1' min={0.1} max={500} step={0.5} value={band.up_to}
            placeholder={t('No limit (heavier)')} aria-label={t('Weight up to (kg)')}
            onChange={(v) => set(i, 'up_to', v)} />
          <InputNumber className='w-full' min={0} max={100000} value={band.fee} aria-label={t('Charge (৳)')}
            onChange={(v) => set(i, 'fee', v ?? 0)} />
          <InputNumber className='w-full' min={0} max={100000} value={band.fragile_surcharge} aria-label={t('Fragile extra (৳)')}
            onChange={(v) => set(i, 'fragile_surcharge', v ?? 0)} />
          <Button icon={<DeleteOutlined />} aria-label={t('Remove band')} disabled={bands.length <= 1}
            onClick={() => setBands(bands.filter((_, j) => j !== i))} />
        </div>
      ))}
      {error && <p className='mb-2 text-sm text-danger-text'>{error}</p>}
      <Button icon={<PlusOutlined />} onClick={add} disabled={bands.length >= maxBands}>{t('Add a weight band')}</Button>
      <p className='mt-2 text-xs text-ink-muted'>{t('Leave the weight empty on the last band: it covers every heavier parcel.')}</p>
    </div>
  )
}

export default function ShippingSettings({ settings, examples, districts, maxBands }) {
  const { t, taka } = useT()
  const { flash } = usePage().props
  const { data, setData, put, processing, errors, isDirty } = useForm(settings)

  const submit = (e) => {
    e.preventDefault()
    put('/admin/settings/shipping', { preserveScroll: true })
  }
  const districtOptions = districts.map((d) => ({ label: d.label, options: d.districts.map((x) => ({ label: x.label, value: x.value })) }))

  return (
    <div>
      <Head title={t('Delivery charges')} />
      <div className='mb-6'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{t('Delivery charges')}</h1>
        <p className='mt-1 text-ink-muted'>{t('Each artist sends their own parcel, so the charge is worked out per parcel: by zone and weight, plus an extra for fragile work.')}</p>
      </div>

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}

      <form onSubmit={submit} noValidate>
        <Row gutter={[16, 16]} className='mb-6'>
          {ZONES.map(([zone, name]) => (
            <Col key={zone} xs={24} xl={12}>
              <Card title={t(name)} className='h-full'>
                <Bands zone={zone} bands={data.bands[zone]} maxBands={maxBands}
                  setBands={(bands) => setData('bands', { ...data.bands, [zone]: bands })}
                  error={errors[`bands.${zone}`] ?? Object.entries(errors).find(([k]) => k.startsWith(`bands.${zone}.`))?.[1]} />
                <p className='mt-4 rounded bg-paper-100 p-3 text-xs text-ink-muted'>
                  {t('Saved now: a 0.5 kg parcel :light, a 3 kg parcel :heavy, a 3 kg fragile parcel :fragile.', {
                    light: taka(examples[zone].light), heavy: taka(examples[zone].heavy), fragile: taka(examples[zone].fragile),
                  })}
                </p>
              </Card>
            </Col>
          ))}
        </Row>

        <Card title={t('Zones and weight')} className='mb-6'>
          <Row gutter={[16, 16]}>
            <Col xs={24} lg={16}>
              <label className='block'>
                <span className='mb-1 block text-sm text-ink-muted'>{t('Districts charged at the inside-Dhaka rate')}</span>
                <Select mode='multiple' className='w-full' options={districtOptions} value={data.inside_districts}
                  optionFilterProp='label' onChange={(v) => setData('inside_districts', v)}
                  status={errors.inside_districts && 'error'} />
                {errors.inside_districts && <span className='mt-1 block text-sm text-danger-text'>{errors.inside_districts}</span>}
              </label>
            </Col>
            <Col xs={24} sm={12} lg={8}>
              <label className='block'>
                <span className='mb-1 block text-sm text-ink-muted'>{t('Weight when the artist gave none (kg)')}</span>
                <InputNumber className='w-full' min={0.1} max={100} step={0.5} value={data.default_weight}
                  onChange={(v) => setData('default_weight', v)} status={errors.default_weight && 'error'} />
                {errors.default_weight && <span className='mt-1 block text-sm text-danger-text'>{errors.default_weight}</span>}
              </label>
            </Col>
          </Row>
        </Card>

        <Button type='primary' htmlType='submit' size='large' loading={processing} disabled={!isDirty}>{t('Save delivery charges')}</Button>
      </form>
    </div>
  )
}
