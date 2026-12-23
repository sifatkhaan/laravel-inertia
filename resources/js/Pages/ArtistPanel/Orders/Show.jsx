import { Head, Link, useForm } from '@inertiajs/react'
import { useEffect, useState } from 'react'
import { FiAlertTriangle, FiArrowLeft, FiCamera, FiCheck, FiClock, FiKey, FiPackage, FiPrinter, FiShield, FiTruck, FiX } from 'react-icons/fi'
import Alert from '../../../components/ui/Alert'
import Badge from '../../../components/ui/Badge'
import Button from '../../../components/ui/Button'
import Card from '../../../components/ui/Card'
import { useT } from '../../../lib/i18n'
import { RETURN_REASONS, RETURN_STATUS } from '../../../lib/ledger'
import { COURIERS, HAND_CARRIERS, PARCEL_STATUS, TIERS } from './status'

const STEPS = [['pending', 'Confirm'], ['confirmed', 'Pack'], ['packed', 'Send'], ['picked_up', 'On the way'], ['delivered', 'Delivered']]
const STEP_OF = { pending: 0, confirmed: 1, packed: 2, picked_up: 3, in_transit: 3, out_for_delivery: 3, delivery_failed: 3, delivered: 4, completed: 4 }

const PACKING_TIPS = [
  'Wrap the artwork in bubble wrap, at least two layers.',
  'Put corner guards on frames and canvases.',
  'On glass, tape an X with masking tape so broken glass stays in place.',
  'Use a strong box with no empty space inside; fill gaps with paper.',
  'Write "FRAGILE" on every side if it can break.',
]

const HISTORY = {
  pending: 'Order received', confirmed: 'You confirmed', packed: 'Packed', picked_up: 'Handed to the courier', in_transit: 'On the way',
  out_for_delivery: 'Out for delivery', delivered: 'Delivered', completed: 'Completed', cancelled: 'Cancelled', delivery_failed: 'Delivery failed',
}

const field = 'mt-1 block w-full rounded border border-paper-400 bg-white px-3 py-2 text-base focus:border-sage-600 focus:outline-none focus:ring-1 focus:ring-sage-600'

function when(locale, value) {
  return new Date(value).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' })
}

function Errors({ errors }) {
  const list = Object.values(errors)
  return list.length > 0 && <Alert tone='danger' className='mb-4'>{list.map((e, i) => <span key={i} className='block'>{e}</span>)}</Alert>
}

function Decline({ id }) {
  const { t } = useT()
  const [open, setOpen] = useState(false)
  const form = useForm({ reason: '' })
  if (!open) {
    return <button type='button' onClick={() => setOpen(true)} className='text-sm text-danger-text underline-offset-2 hover:underline'>{t("I can't send this")}</button>
  }
  return (
    <form className='mt-2 rounded border border-danger-text/30 bg-danger-bg/40 p-3'
      onSubmit={(e) => { e.preventDefault(); form.post(`/artist/orders/${id}/decline`) }}>
      <label className='text-sm font-medium' htmlFor='reason'>{t('Why can\'t you send it?')}</label>
      <textarea id='reason' rows={2} maxLength={500} required minLength={5} className={field} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
      {form.errors.reason && <p className='mt-1 text-sm text-danger-text'>{form.errors.reason}</p>}
      <p className='mt-2 text-xs text-ink-muted'>{t('The order is cancelled, the customer is told and your artwork goes back on sale.')}</p>
      <div className='mt-3 flex gap-2'>
        <Button type='submit' size='sm' variant='danger' loading={form.processing}><FiX aria-hidden /> {t('Cancel the order')}</Button>
        <Button size='sm' variant='ghost' onClick={() => setOpen(false)}>{t('Keep it')}</Button>
      </div>
    </form>
  )
}

function Confirm({ parcel }) {
  const { t, locale } = useT()
  const form = useForm({})
  return (
    <Card className='mb-5 border-warning-text/40'>
      <h2 className='flex items-center gap-2 font-semibold'><FiClock aria-hidden /> {t('Can you send this?')}</h2>
      <p className='mt-1 text-sm text-ink-muted'>
        {t('Check the artwork is ready and in good condition. Confirm by :time, or the order is cancelled.', { time: when(locale, parcel.confirm_by) })}
      </p>
      <Errors errors={form.errors} />
      <div className='mt-4 flex flex-wrap items-center gap-4'>
        <Button variant='secondary' loading={form.processing} onClick={() => form.post(`/artist/orders/${parcel.id}/confirm`, { preserveScroll: true })}>
          <FiCheck aria-hidden /> {t('Yes, I can send it')}
        </Button>
        <Decline id={parcel.id} />
      </div>
    </Card>
  )
}

/** Chosen photos with small previews. Each pick adds to the list (a phone camera gives one photo at a time); each photo can be removed. */
function PhotoPicker({ label, files, max, onChange }) {
  const { t, n } = useT()
  const [previews, setPreviews] = useState([])
  useEffect(() => {
    const urls = files.map((f) => URL.createObjectURL(f))
    setPreviews(urls)
    return () => urls.forEach((u) => URL.revokeObjectURL(u))
  }, [files])
  const full = files.length >= max
  const add = (e) => {
    const picked = Array.from(e.target.files ?? [])
    e.target.value = ''
    const key = (f) => f.name + ':' + f.size + ':' + f.lastModified
    const seen = new Set(files.map(key))
    onChange([...files, ...picked.filter((f) => !seen.has(key(f)))].slice(0, max))
  }

  return (
    <>
      <label className={'block text-sm font-medium' + (full ? '' : ' cursor-pointer')}>
        {label}
        <span className={'mt-1 flex items-center justify-center gap-2 rounded border border-dashed p-4 text-ink-muted ' + (full ? 'border-paper-300 opacity-60' : 'border-paper-400 hover:border-sage-600')}>
          <FiCamera aria-hidden />
          {full ? t(':count of :max photos added', { count: n(files.length), max: n(max) })
            : files.length ? t(':count of :max photos added. Add more', { count: n(files.length), max: n(max) }) : t('Take or choose photos')}
          <input type='file' accept='image/jpeg,image/png,image/webp' multiple className='sr-only' disabled={full} onChange={add} />
        </span>
      </label>
      {previews.length > 0 && (
        <div className='mt-2 grid grid-cols-4 gap-2'>
          {previews.map((src, i) => (
            <div key={src} className='relative'>
              <img src={src} alt='' className='aspect-square w-full rounded object-cover' />
              <button type='button' onClick={() => onChange(files.filter((_, j) => j !== i))} aria-label={t('Remove photo :number', { number: n(i + 1) })}
                className='absolute right-1 top-1 flex h-7 w-7 items-center justify-center rounded-full bg-ink/70 text-paper-50 hover:bg-ink'>
                <FiX aria-hidden />
              </button>
            </div>
          ))}
        </div>
      )}
    </>
  )
}

function Pack({ parcel, maxPhotos, conditionPhotos }) {
  const { t, n, taka } = useT()
  const valuable = parcel.tier !== 'standard'
  const form = useForm({ photos: [], condition_photos: [], declared_value: parcel.value })
  const needCondition = valuable ? Math.max(0, conditionPhotos.min - form.data.condition_photos.length) : 0
  const needPacked = form.data.photos.length > 0 ? 0 : 1
  const ready = needCondition === 0 && needPacked === 0

  return (
    <Card className='mb-5 border-clay-600/30'>
      <h2 className='flex items-center gap-2 font-semibold'><FiPackage aria-hidden /> {t('Pack it')}</h2>
      <ul className='mt-2 list-disc space-y-1 pl-5 text-sm text-ink-muted'>
        {PACKING_TIPS.map((tip) => <li key={tip}>{t(tip)}</li>)}
      </ul>
      <p className='mt-2 text-sm'>{t('The courier does not pay for damage from weak packing. Photos of the packed parcel are your proof.')}</p>
      <form className='mt-4' onSubmit={(e) => { e.preventDefault(); form.post(`/artist/orders/${parcel.id}/pack`, { forceFormData: true, preserveScroll: true }) }}>
        <Errors errors={form.errors} />
        {valuable && (
          <div className='mb-4'>
            <PhotoPicker label={t('Photos of the artwork itself before packing (:min to :max): front, back and corners', { min: n(conditionPhotos.min), max: n(conditionPhotos.max) })}
              files={form.data.condition_photos} max={conditionPhotos.max} onChange={(files) => form.setData('condition_photos', files)} />
            <p className='mt-1 text-xs text-ink-muted'>{t('A valuable piece: these show its condition when it left you. They are your proof if anything is disputed.')}</p>
          </div>
        )}
        <PhotoPicker label={t('Photos of the packed parcel (1 to :max)', { max: n(maxPhotos) })}
          files={form.data.photos} max={maxPhotos} onChange={(files) => form.setData('photos', files)} />
        <label className='mt-4 block text-sm font-medium' htmlFor='declared_value'>{t('Value for the courier booking (৳)')}</label>
        <input id='declared_value' type='number' min={0} step='1' inputMode='numeric' className={field}
          value={form.data.declared_value} onChange={(e) => form.setData('declared_value', e.target.value)} />
        <p className='mt-1 text-xs text-ink-muted'>{t('The price paid is :amount. Book with this value so you can claim if the courier damages it.', { amount: taka(parcel.value) })}</p>
        <div className='mt-4 flex flex-wrap items-center gap-4'>
          <Button type='submit' variant='secondary' loading={form.processing} disabled={!ready}><FiCheck aria-hidden /> {t('It is packed')}</Button>
          <Decline id={parcel.id} />
        </div>
        {!ready && (
          <p className='mt-2 text-sm text-ink-muted' role='status'>
            {needCondition > 0 && t('Add :count more photos of the artwork itself.', { count: n(needCondition) })}
            {needCondition > 0 && needPacked > 0 && ' '}
            {needPacked > 0 && t('Add at least one photo of the packed parcel.')}
          </p>
        )}
      </form>
    </Card>
  )
}

/** A white-glove parcel: who carries it and when it will be handed over. */
function HandShip({ parcel }) {
  const { t } = useT()
  const form = useForm({ courier: 'artist', handover_at: '' })
  return (
    <Card className='mb-5 border-clay-600/30'>
      <h2 className='flex items-center gap-2 font-semibold'><FiTruck aria-hidden /> {t('Plan the handover')}</h2>
      <p className='mt-1 text-sm text-ink-muted'>{t('Call the customer and agree a time. When you set it, the customer gets their handover code by email.')}</p>
      <form className='mt-4 space-y-4' onSubmit={(e) => { e.preventDefault(); form.post(`/artist/orders/${parcel.id}/ship`, { preserveScroll: true }) }}>
        <Errors errors={form.errors} />
        <fieldset>
          <legend className='text-sm font-medium'>{t('Who hands it over')}</legend>
          <div className='mt-1 space-y-2'>
            {Object.entries(HAND_CARRIERS).map(([key, label]) => (
              <label key={key} className={`flex cursor-pointer items-center gap-2 rounded border px-3 py-2 text-sm ${form.data.courier === key ? 'border-sage-600 bg-sage-50' : 'border-paper-400'}`}>
                <input type='radio' name='courier' value={key} checked={form.data.courier === key} onChange={() => form.setData('courier', key)} className='accent-sage-600' />
                {t(label)}
              </label>
            ))}
          </div>
        </fieldset>
        <label className='block text-sm font-medium'>
          {t('Handover date and time')}
          <input type='datetime-local' required className={field} value={form.data.handover_at} onChange={(e) => form.setData('handover_at', e.target.value)} />
        </label>
        <Button type='submit' variant='secondary' loading={form.processing}><FiCheck aria-hidden /> {t('Set the handover')}</Button>
      </form>
    </Card>
  )
}

/** At the handover the artist enters the code the customer gives after checking the artwork. */
function Handover({ parcel }) {
  const { t, locale } = useT()
  const form = useForm({ code: '' })
  return (
    <Card className='mb-5 border-sage-600/40'>
      <h2 className='flex items-center gap-2 font-semibold'><FiKey aria-hidden /> {t('Hand it over')}</h2>
      {parcel.handover_at && <p className='mt-1 text-sm'>{t('Agreed time: :time', { time: when(locale, parcel.handover_at) })}</p>}
      <p className='mt-1 text-sm text-ink-muted'>{t('Let the customer open it and check it. When they are happy, they tell you their 6-digit code. Enter it here.')}</p>
      <form className='mt-4 flex flex-wrap items-end gap-3' onSubmit={(e) => { e.preventDefault(); form.post(`/artist/orders/${parcel.id}/handover`, { preserveScroll: true }) }}>
        <label className='text-sm font-medium'>
          {t('Customer\'s code')}
          <input required inputMode='numeric' pattern='\d{6}' maxLength={6} autoComplete='off' className={`${field} w-40 font-mono text-lg tracking-widest`}
            value={form.data.code} onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, ''))} />
        </label>
        <Button type='submit' variant='secondary' loading={form.processing}><FiCheck aria-hidden /> {t('Handed over')}</Button>
      </form>
      {form.errors.code && <p className='mt-2 text-sm text-danger-text'>{form.errors.code}</p>}
      {form.errors.shipment && <p className='mt-2 text-sm text-danger-text'>{form.errors.shipment}</p>}
    </Card>
  )
}

function Ship({ parcel, suggestedCourier }) {
  const { t } = useT()
  const form = useForm({ courier: suggestedCourier, tracking_number: '', consignment_id: '' })
  return (
    <Card className='mb-5 border-clay-600/30'>
      <h2 className='flex items-center gap-2 font-semibold'><FiTruck aria-hidden /> {t('Hand it to the courier')}</h2>
      <p className='mt-1 text-sm text-ink-muted'>{t('Book the parcel with the courier, then enter the tracking number they give you.')}</p>
      <form className='mt-4 space-y-4' onSubmit={(e) => { e.preventDefault(); form.post(`/artist/orders/${parcel.id}/ship`, { preserveScroll: true }) }}>
        <Errors errors={form.errors} />
        <fieldset>
          <legend className='text-sm font-medium'>{t('Courier')}</legend>
          <div className='mt-1 flex flex-wrap gap-2'>
            {Object.entries(COURIERS).map(([key, label]) => (
              <label key={key} className={`flex cursor-pointer items-center gap-2 rounded border px-3 py-2 text-sm ${form.data.courier === key ? 'border-sage-600 bg-sage-50' : 'border-paper-400'}`}>
                <input type='radio' name='courier' value={key} checked={form.data.courier === key} onChange={() => form.setData('courier', key)} className='accent-sage-600' />
                {t(label)}{key === suggestedCourier && <span className='text-xs text-ink-muted'>({t('suggested')})</span>}
              </label>
            ))}
          </div>
        </fieldset>
        <label className='block text-sm font-medium'>
          {t('Tracking number')}
          <input required maxLength={40} autoComplete='off' className={`${field} font-mono uppercase`} value={form.data.tracking_number}
            onChange={(e) => form.setData('tracking_number', e.target.value.trim())} />
        </label>
        <label className='block text-sm font-medium'>
          {t('Consignment ID (if the courier gave one)')}
          <input maxLength={60} autoComplete='off' className={`${field} font-mono`} value={form.data.consignment_id}
            onChange={(e) => form.setData('consignment_id', e.target.value.trim())} />
        </label>
        <Button type='submit' variant='secondary' loading={form.processing}><FiCheck aria-hidden /> {t('It is sent')}</Button>
      </form>
    </Card>
  )
}

export default function ArtistOrder({ parcel, suggestedCourier, maxPhotos, conditionPhotos, securedMin }) {
  const { t, n, taka, date, locale } = useT()
  const [label, tone] = PARCEL_STATUS[parcel.status] ?? [parcel.status, 'neutral']
  const step = STEP_OF[parcel.status]
  const a = parcel.address

  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={parcel.number} />
      <Link href='/artist/orders' className='inline-flex items-center gap-1 text-sm text-ink-muted hover:text-ink'><FiArrowLeft aria-hidden /> {t('Orders')}</Link>
      <div className='mb-4 mt-2 flex flex-wrap items-center gap-2'>
        <h1 className='font-mono text-xl font-semibold sm:text-2xl'>{parcel.number}</h1>
        <Badge tone={tone}>{t(label)}</Badge>
        <span className='text-sm text-ink-muted'>{date(parcel.placed_at)}</span>
      </div>

      {step !== undefined && (
        <ol className='mb-5 flex gap-1' aria-label={t('Steps')}>
          {STEPS.map(([key, name], i) => (
            <li key={key} className='flex-1'>
              <span className={`block h-1.5 rounded-full ${i <= step ? 'bg-sage-600' : 'bg-paper-300'}`} />
              <span className={`mt-1 block text-center text-[0.7rem] sm:text-xs ${i === step ? 'font-semibold text-ink' : 'text-ink-muted'}`}>{t(name)}</span>
            </li>
          ))}
        </ol>
      )}

      {TIERS[parcel.tier] && !['delivered', 'completed', 'cancelled'].includes(parcel.status) && (
        <Alert tone='info' className='mb-5'>
          <FiShield aria-hidden className='mr-1 inline' /> <strong>{t(TIERS[parcel.tier][0])}</strong>: {t(TIERS[parcel.tier][1], { amount: taka(securedMin) })}
        </Alert>
      )}
      {parcel.is_fragile && ['pending', 'confirmed'].includes(parcel.status) && (
        <Alert tone='warning' className='mb-5'><FiAlertTriangle aria-hidden className='mr-1 inline' /> {t('Fragile: pack it with extra care.')}</Alert>
      )}
      {parcel.status === 'cancelled' && parcel.cancel_reason && <Alert tone='danger' className='mb-5'>{t('Cancelled')}: {parcel.cancel_reason}</Alert>}

      {parcel.status === 'pending' && <Confirm parcel={parcel} />}
      {parcel.status === 'confirmed' && <Pack parcel={parcel} maxPhotos={maxPhotos} conditionPhotos={conditionPhotos} />}
      {parcel.status === 'packed' && (parcel.tier === 'white_glove' ? <HandShip parcel={parcel} /> : <Ship parcel={parcel} suggestedCourier={suggestedCourier} />)}
      {parcel.tier === 'white_glove' && parcel.courier === 'artist' && ['picked_up', 'in_transit', 'out_for_delivery', 'delivery_failed'].includes(parcel.status) && <Handover parcel={parcel} />}
      {parcel.tier === 'white_glove' && parcel.courier === 'platform' && ['picked_up', 'in_transit', 'out_for_delivery'].includes(parcel.status) && (
        <Alert tone='info' className='mb-5'>{t('Our team will collect it from you and hand it over on :time.', { time: when(locale, parcel.handover_at) })}</Alert>
      )}

      {parcel.tracking_number && (
        <Card className='mb-5'>
          <h2 className='font-semibold'>{t('Courier')}</h2>
          <p className='mt-1 text-sm'>{t(COURIERS[parcel.courier] ?? parcel.courier)} · <span className='font-mono'>{parcel.tracking_number}</span>
            {parcel.consignment_id && <span className='text-ink-muted'> · {parcel.consignment_id}</span>}</p>
          <p className='text-xs text-ink-muted'>{t('Booked value :amount', { amount: taka(parcel.declared_value) })}</p>
        </Card>
      )}

      <Card className='mb-5' padded={false}>
        <h2 className='px-5 pt-4 font-semibold'>{t('What to send')}</h2>
        <ul className='divide-y divide-paper-200 px-5'>
          {parcel.items.map((item, i) => (
            <li key={i} className='flex items-center gap-3 py-3'>
              {item.image_url && <img src={item.image_url} alt='' className='h-14 w-12 shrink-0 rounded object-cover' />}
              <span className='min-w-0 flex-1 text-sm'>
                <span className='block font-medium'>{item.title}</span>
                <span className='block text-ink-muted'>× {n(item.quantity)}{item.gift_wrap && ` · ${t('Gift wrap')}`}</span>
                <span className='block text-xs text-ink-muted'>{t('Price :price · commission :amount', { price: taka(item.line_total), amount: taka(item.commission_amount) })}</span>
                {item.return && (
                  <span className='mt-1 flex flex-wrap items-center gap-2 text-xs'>
                    <Badge tone={RETURN_STATUS[item.return.status]?.[1] ?? 'neutral'}>{t(RETURN_STATUS[item.return.status]?.[0] ?? item.return.status)}</Badge>
                    <span className='text-ink-muted'>{t(RETURN_REASONS[item.return.reason] ?? item.return.reason)}</span>
                  </span>
                )}
              </span>
              <span className='whitespace-nowrap text-sm font-medium text-sage-700'>{taka(item.artist_earning)}</span>
            </li>
          ))}
        </ul>
        <p className='flex justify-between border-t border-paper-200 px-5 py-3 text-sm font-semibold'>
          <span>{t('You get')}</span><span className='text-sage-700'>{taka(parcel.earning)}</span>
        </p>
        <p className='px-5 pb-4 text-xs text-ink-muted'>{t('Your share is added to your balance after the delivery and return time are over.')}</p>
      </Card>

      <Card className='mb-5'>
        <h2 className='font-semibold'>{t('Deliver to')}</h2>
        {a ? (
          <p className='mt-1 text-sm'>
            {a.recipient_name} · <a href={`tel:${a.phone}`} className='underline'>{a.phone}</a><br />
            {a.address_line}<br />
            {[a.area, a.upazila, a.district_name].filter(Boolean).join(', ')}{a.postcode ? ` - ${a.postcode}` : ''}
          </p>
        ) : (
          <p className='mt-1 text-sm text-ink-muted'>
            {parcel.district}{['pending'].includes(parcel.status) && ` · ${t('The full address shows once you confirm.')}`}
          </p>
        )}
        {parcel.cod && a && <p className='mt-2 rounded bg-warning-bg p-2 text-sm text-warning-text'>{t('Cash on delivery: book it so the courier collects :amount from the customer.', { amount: taka(parcel.cod_amount) })}</p>}
        {a && ['confirmed', 'packed'].includes(parcel.status) && (
          <a href={`/artist/orders/${parcel.id}/slip.pdf`} className='mt-3 inline-flex items-center gap-2 rounded border border-paper-400 px-3 py-2 text-sm font-medium hover:border-sage-600'>
            <FiPrinter aria-hidden /> {t('Download the packing slip (PDF)')}
          </a>
        )}
        {parcel.note && <p className='mt-2 rounded bg-paper-100 p-2 text-sm'>{t('Customer note')}: {parcel.note}</p>}
      </Card>

      {parcel.condition_photos.length > 0 && (
        <Card className='mb-5'>
          <h2 className='font-semibold'>{t('Condition photos')}</h2>
          <div className='mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4'>
            {parcel.condition_photos.map((src) => <a key={src} href={src} target='_blank' rel='noreferrer'><img src={src} alt='' className='aspect-square w-full rounded object-cover' /></a>)}
          </div>
        </Card>
      )}

      {parcel.photos.length > 0 && (
        <Card className='mb-5'>
          <h2 className='font-semibold'>{t('Packing photos')}</h2>
          <div className='mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4'>
            {parcel.photos.map((src) => <a key={src} href={src} target='_blank' rel='noreferrer'><img src={src} alt='' className='aspect-square w-full rounded object-cover' /></a>)}
          </div>
        </Card>
      )}

      <Card>
        <h2 className='font-semibold'>{t('History')}</h2>
        <ul className='mt-2 space-y-1 text-sm'>
          {parcel.history.map((h, i) => (
            <li key={i} className='flex justify-between gap-3'><span>{t(HISTORY[h.to] ?? h.to)}</span><span className='text-ink-muted'>{when(locale, h.at)}</span></li>
          ))}
        </ul>
      </Card>
    </div>
  )
}
