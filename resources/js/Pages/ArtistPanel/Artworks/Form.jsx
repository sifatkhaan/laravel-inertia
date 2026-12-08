import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useEffect, useRef, useState } from 'react'
import { FiAlertTriangle, FiArrowLeft, FiExternalLink, FiImage, FiStar, FiTrash2, FiUpload } from 'react-icons/fi'
import { TextAreaField } from '../../../components/ArtistApplication'
import FormField, { inputClass } from '../../../components/FormField'
import InputError from '../../../components/InputError'
import InputLabel from '../../../components/InputLabel'
import Alert from '../../../components/ui/Alert'
import Badge from '../../../components/ui/Badge'
import Button from '../../../components/ui/Button'
import Card from '../../../components/ui/Card'
import { useT } from '../../../lib/i18n'
import { STATUS } from './status'

const KIND_LABELS = { painting: 'Painting', sketch: 'Drawing or sketch', sculpture: 'Sculpture', photography: 'Photograph', digital: 'Digital art', craft: 'Craft' }
const SURFACE_LABELS = { paper: 'Paper', canvas: 'Canvas', board: 'Board', wood: 'Wood', metal: 'Metal', other: 'Other' }

function Select({ id, label, error, children, ...props }) {
  return (
    <div className='mb-4'>
      <InputLabel htmlFor={id} value={label} />
      <select id={id} name={id} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-help` : undefined}
        className={`${inputClass} ${error ? 'border-danger-text' : ''}`} {...props}>{children}</select>
      <InputError id={`${id}-help`} message={error} className='mt-1' />
    </div>
  )
}

function Check({ id, label, hint, checked, onChange, disabled }) {
  return (
    <label htmlFor={id} className='mb-3 flex items-start gap-3'>
      <input id={id} type='checkbox' checked={checked} onChange={(e) => onChange(e.target.checked)} disabled={disabled}
        className='mt-1 h-4 w-4 rounded border-paper-400 text-sage-600 focus:ring-sage-200' />
      <span><span className='block text-ink'>{label}</span>{hint && <span className='block text-xs text-ink-muted'>{hint}</span>}</span>
    </label>
  )
}

/** Photos go up one at a time: big phone photos never hit the upload limit together. */
function Photos({ artwork, limits }) {
  const { t, n } = useT()
  const { errors } = usePage().props
  const input = useRef(null)
  const [progress, setProgress] = useState(null)
  const [error, setError] = useState(null)
  const images = artwork.images
  const canChange = artwork.editable
  const room = limits.images - images.length

  const upload = async (files) => {
    setError(null)
    const list = Array.from(files).slice(0, room)
    for (let i = 0; i < list.length; i++) {
      setProgress({ done: i, total: list.length, percent: 0 })
      const failed = await new Promise((resolve) => {
        router.post(`/artist/artworks/${artwork.id}/images`, { file: list[i] }, {
          forceFormData: true, preserveScroll: true, preserveState: true,
          onProgress: (p) => setProgress({ done: i, total: list.length, percent: p?.percentage ?? 0 }),
          onError: (errs) => resolve(errs.file ?? Object.values(errs)[0]),
          onSuccess: (page) => resolve(page.props.errors?.file ?? null),
          onCancel: () => resolve(null),
        })
      })
      if (failed) { setError(failed); break }
    }
    setProgress(null)
  }

  const remove = (image) => {
    if (window.confirm(t('Remove this photo?'))) {
      router.delete(`/artist/artworks/${artwork.id}/images/${image.id}`, { preserveScroll: true })
    }
  }

  return (
    <Card className='mb-6'>
      <div className='flex flex-wrap items-baseline justify-between gap-2'>
        <h2 className='text-xl font-semibold'>{t('Photos')}</h2>
        <span className='text-sm text-ink-muted'>{t(':count of :max added', { count: n(images.length), max: n(limits.images) })}</span>
      </div>
      <p className='mb-4 mt-1 text-sm text-ink-muted'>
        {t('Straight on, in daylight, without filters or frames cut off. Add close-ups and the back too. JPG, PNG or WebP, up to :mb MB, shorter side at least :px pixels.', { mb: n(limits.mb), px: n(limits.min_side, { useGrouping: false }) })}
      </p>

      {progress && (
        <Alert tone='info' className='mb-4'>
          {t('Uploading :done of :total… :percent%', { done: n(progress.done + 1), total: n(progress.total), percent: n(Math.round(progress.percent)) })}
        </Alert>
      )}
      {(error || errors.file) && <Alert tone='danger' className='mb-4'>{error || errors.file}</Alert>}

      {images.length > 0 && (
        <ul className='mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4'>
          {images.map((image, i) => (
            <li key={image.id} className='relative aspect-square overflow-hidden rounded bg-paper-200'>
              {image.url
                ? <img src={image.url} alt={t('Photo :number', { number: n(i + 1) })} className='h-full w-full object-cover' />
                : <div className='flex h-full w-full flex-col items-center justify-center gap-1 p-2 text-center text-xs text-ink-muted'><FiImage aria-hidden className='text-lg' />{t('Image is being prepared…')}</div>}
              {image.main && <span className='absolute left-1.5 top-1.5 rounded bg-ink/80 px-2 py-0.5 text-xs text-white'>{t('Main photo')}</span>}
              {canChange && (
                <div className='absolute right-1.5 top-1.5 flex gap-1'>
                  {!image.main && (
                    <button type='button' onClick={() => router.post(`/artist/artworks/${artwork.id}/images/${image.id}/main`, {}, { preserveScroll: true })}
                      aria-label={t('Make photo :number the main photo', { number: n(i + 1) })} title={t('Make main photo')}
                      className='flex h-8 w-8 items-center justify-center rounded-full bg-white/90 text-ink shadow hover:bg-white'><FiStar aria-hidden /></button>
                  )}
                  <button type='button' onClick={() => remove(image)} aria-label={t('Remove photo :number', { number: n(i + 1) })}
                    className='flex h-8 w-8 items-center justify-center rounded-full bg-white/90 text-danger-text shadow hover:bg-white'><FiTrash2 aria-hidden /></button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}

      {canChange && room > 0 && (
        <>
          <input ref={input} type='file' accept='image/jpeg,image/png,image/webp' multiple className='sr-only' tabIndex={-1} aria-hidden
            onChange={(e) => { upload(e.target.files); e.target.value = '' }} />
          <Button variant='outline' disabled={Boolean(progress)} onClick={() => input.current?.click()}>
            <FiUpload aria-hidden /> {images.length ? t('Add more photos') : t('Add photos')}
          </Button>
        </>
      )}
    </Card>
  )
}

/** "You get" at the typed price, worked out by the server (the same sums as a real sale). */
function Earning({ price }) {
  const { t, n, taka } = useT()
  const [result, setResult] = useState(null)

  useEffect(() => {
    const value = Number(price)
    if (!Number.isInteger(value) || value < 1) { setResult(null); return }
    const controller = new AbortController()
    const timer = setTimeout(() => {
      fetch(`/artist/artworks/earning?price=${value}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal })
        .then((r) => (r.ok ? r.json() : null)).then(setResult).catch(() => {})
    }, 350)
    return () => { clearTimeout(timer); controller.abort() }
  }, [price])

  if (!result) return null
  return (
    <p className='rounded bg-sage-50 px-3 py-2 text-sm text-sage-800' aria-live='polite'>
      {t('You get :earning. Commission :commission (:rate%).', { earning: taka(result.earning), commission: taka(result.commission), rate: n(result.rate) })}
    </p>
  )
}

export default function ArtworkForm({ artwork, categories, materials, kinds, surfaces, limits, agreementCurrent }) {
  const { t, n, date } = useT()
  const { errors: pageErrors } = usePage().props
  const isNew = !artwork
  const editable = isNew || artwork.editable
  const priceOnly = !isNew && !artwork.editable && artwork.price_editable
  const status = artwork ? STATUS[artwork.status] ?? STATUS.draft : null

  const { data, setData, post, put, processing, errors, isDirty } = useForm({
    title_en: artwork?.title_en ?? '',
    title_bn: artwork?.title_bn ?? '',
    description_en: artwork?.description_en ?? '',
    description_bn: artwork?.description_bn ?? '',
    story: artwork?.story ?? '',
    category_id: artwork?.category_id ?? '',
    kind: artwork?.kind ?? 'painting',
    surface: artwork?.surface ?? '',
    material_ids: artwork?.material_ids ?? [],
    year_created: artwork?.year_created ?? '',
    width: artwork?.width ?? '',
    height: artwork?.height ?? '',
    depth: artwork?.depth ?? '',
    unit: artwork?.unit ?? 'cm',
    weight_kg: artwork?.weight_kg ?? '',
    is_framed: artwork?.is_framed ?? false,
    is_fragile: artwork?.is_fragile ?? false,
    ready_to_ship_days: artwork?.ready_to_ship_days ?? 3,
    price: artwork?.price ?? '',
    compare_at_price: artwork?.compare_at_price ?? '',
  })
  const needsDepth = ['sculpture', 'craft'].includes(data.kind)
  const [busy, setBusy] = useState(false)

  // On a phone the first mistake is often far above the button: take the artist to it.
  const showFirstError = () => setTimeout(() => {
    const field = document.querySelector('form [aria-invalid="true"]')
    field?.scrollIntoView({ block: 'center', behavior: 'smooth' })
    field?.focus({ preventScroll: true })
  }, 50)

  const save = (e) => {
    e.preventDefault()
    const options = { preserveScroll: true, onError: showFirstError }
    if (isNew) post('/artist/artworks', options)
    else put(`/artist/artworks/${artwork.id}`, options)
  }

  const action = (path, question) => {
    if (question && !window.confirm(question)) return
    router.post(`/artist/artworks/${artwork.id}/${path}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })
  }

  const destroy = () => {
    if (window.confirm(t('Delete this artwork? Its photos are deleted too. This cannot be undone.'))) {
      router.delete(`/artist/artworks/${artwork.id}`)
    }
  }

  const toggleMaterial = (id) => setData('material_ids', data.material_ids.includes(id) ? data.material_ids.filter((m) => m !== id) : [...data.material_ids, id])
  const field = (key) => ({ value: data[key] ?? '', onChange: (e) => setData(key, e.target.value), error: errors[key] })
  const canDelete = Boolean(artwork?.can_delete)

  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={isNew ? t('Add artwork') : t('Edit artwork')} />
      <Link href='/artist/artworks' className='mb-3 inline-flex items-center gap-1 text-sm text-ink-muted hover:text-ink'><FiArrowLeft aria-hidden /> {t('My artworks')}</Link>
      <div className='mb-5 flex flex-wrap items-center gap-3'>
        <h1 className='text-2xl font-semibold sm:text-3xl'>{isNew ? t('Add artwork') : (data.title_en || data.title_bn || t('Edit artwork'))}</h1>
        {status && <Badge tone={status.tone}>{t(status.label)}</Badge>}
      </div>

      {status && (
        <Alert tone={artwork.status === 'changes_requested' || artwork.status === 'rejected' ? 'warning' : 'info'} className='mb-6'>
          <p>{t(status.help)}</p>
          {artwork.reason && <p className='mt-2'><strong>{t('Message from our team:')}</strong> <span className='whitespace-pre-line'>{artwork.reason}</span></p>}
          {artwork.submitted_at && artwork.status === 'pending_review' && <p className='mt-1 text-xs'>{t('Sent on :date', { date: date(artwork.submitted_at) })}</p>}
          {artwork.public_url && <a href={artwork.public_url} target='_blank' rel='noopener' className='mt-2 inline-flex items-center gap-1 font-medium underline'>{t('See it in the shop')} <FiExternalLink aria-hidden /></a>}
        </Alert>
      )}

      {isNew && <Alert tone='info' className='mb-6'>{t('First the details. After saving you can add photos, then send it for review.')}</Alert>}

      {artwork && <Photos artwork={artwork} limits={limits} />}

      <form onSubmit={save} noValidate>
        <fieldset disabled={!editable} className='min-w-0'>
          <Card className='mb-6'>
            <h2 className='mb-1 text-xl font-semibold'>{t('About the artwork')}</h2>
            <p className='mb-4 text-sm text-ink-muted'>{t('Write in Bangla, English or both. Buyers see their own language when you give both.')}</p>
            <div className='grid gap-x-4 sm:grid-cols-2'>
              <FormField id='title_bn' label={t('Title in Bangla')} maxLength={120} lang='bn' {...field('title_bn')} />
              <FormField id='title_en' label={t('Title in English')} maxLength={120} lang='en' {...field('title_en')} />
            </div>
            <div className='grid gap-x-4 sm:grid-cols-2'>
              <Select id='category_id' label={t('Category')} {...field('category_id')}>
                <option value=''>{t('Choose a category')}</option>
                {categories.map((group) => (
                  <optgroup key={group.label} label={group.label}>
                    {group.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </optgroup>
                ))}
              </Select>
              <Select id='kind' label={t('Type of work')} {...field('kind')}>
                {kinds.map((kind) => <option key={kind} value={kind}>{t(KIND_LABELS[kind] ?? kind)}</option>)}
              </Select>
              <Select id='surface' label={t('Made on')} {...field('surface')}>
                <option value=''>{t('Not on a surface')}</option>
                {surfaces.map((surface) => <option key={surface} value={surface}>{t(SURFACE_LABELS[surface] ?? surface)}</option>)}
              </Select>
              <FormField id='year_created' type='number' inputMode='numeric' label={t('Year made (optional)')} min={1900} max={new Date().getFullYear()} {...field('year_created')} />
            </div>
            {materials.length > 0 && (
              <fieldset className='mb-4'>
                <legend className='mb-2 block text-sm font-medium text-ink'>{t('Materials (optional)')}</legend>
                <div className='flex flex-wrap gap-2'>
                  {materials.map((material) => {
                    const on = data.material_ids.includes(material.value)
                    return (
                      <button key={material.value} type='button' aria-pressed={on} onClick={() => toggleMaterial(material.value)}
                        className={`rounded-full border px-3 py-1 text-sm ${on ? 'border-sage-600 bg-sage-50 text-sage-800' : 'border-paper-400 text-ink-muted hover:text-ink'}`}>
                        {material.label}
                      </button>
                    )
                  })}
                </div>
                <InputError message={errors.material_ids} className='mt-1' />
              </fieldset>
            )}
            <TextAreaField id='description_bn' label={t('Description in Bangla')} rows={4} maxLength={5000} lang='bn' value={data.description_bn}
              onChange={(e) => setData('description_bn', e.target.value)} error={errors.description_bn}
              hint={t('What it shows, the colours and the feeling. At least :min characters.', { min: n(30) })} />
            <TextAreaField id='description_en' label={t('Description in English')} rows={4} maxLength={5000} lang='en' value={data.description_en}
              onChange={(e) => setData('description_en', e.target.value)} error={errors.description_en} />
            <TextAreaField id='story' label={t('The story behind it (optional)')} rows={3} maxLength={5000} value={data.story}
              onChange={(e) => setData('story', e.target.value)} error={errors.story} />
          </Card>

          <Card className='mb-6'>
            <h2 className='mb-4 text-xl font-semibold'>{t('Size and delivery')}</h2>
            <div className='grid grid-cols-2 gap-x-4 sm:grid-cols-4'>
              <FormField id='width' type='number' inputMode='decimal' step='0.1' min={1} label={t('Width')} {...field('width')} />
              <FormField id='height' type='number' inputMode='decimal' step='0.1' min={1} label={t('Height')} {...field('height')} />
              <FormField id='depth' type='number' inputMode='decimal' step='0.1' min={0} label={needsDepth ? t('Depth') : t('Depth (optional)')} {...field('depth')} />
              <Select id='unit' label={t('Unit')} {...field('unit')}>
                <option value='cm'>{t('cm')}</option>
                <option value='inch'>{t('inch')}</option>
              </Select>
            </div>
            <div className='grid gap-x-4 sm:grid-cols-2'>
              <FormField id='weight_kg' type='number' inputMode='decimal' step='0.01' min={0} label={t('Weight in kg (optional)')} {...field('weight_kg')} />
              <FormField id='ready_to_ship_days' type='number' inputMode='numeric' min={1} max={30} label={t('Ready to send in (days)')}
                hint={t('Days you need to pack it after an order.')} {...field('ready_to_ship_days')} />
            </div>
            <Check id='is_framed' label={t('It comes framed')} checked={data.is_framed} onChange={(v) => setData('is_framed', v)} disabled={!editable} />
            <Check id='is_fragile' label={t('It is fragile')} hint={t('Glass, ceramic or sculpture: it gets extra packing and a careful courier.')}
              checked={data.is_fragile} onChange={(v) => setData('is_fragile', v)} disabled={!editable} />
          </Card>
        </fieldset>

        <fieldset disabled={!(editable || priceOnly)} className='min-w-0'>
          <Card className='mb-6'>
            <h2 className='mb-4 text-xl font-semibold'>{t('Price')}</h2>
            <div className='grid gap-x-4 sm:grid-cols-2'>
              <FormField id='price' type='number' inputMode='numeric' step='1' min={limits.min_price} max={limits.max_price}
                label={t('Price in taka')} hint={t('Whole taka, including your frame. Delivery is added at checkout.')} {...field('price')} />
              <FormField id='compare_at_price' type='number' inputMode='numeric' step='1' min={0}
                label={t('Earlier price (optional)')} hint={t('Only if you really sold it for more before. It shows as a discount.')} {...field('compare_at_price')} />
            </div>
            <Earning price={data.price} />
          </Card>
        </fieldset>

        {(editable || priceOnly) && (
          <div className='mb-6 flex flex-wrap items-center justify-end gap-3'>
            {!isNew && isDirty && <span className='text-sm text-ink-muted'>{t('You have unsaved changes.')}</span>}
            <Button type='submit' variant={isNew ? 'primary' : 'outline'} loading={processing}>
              {isNew ? t('Save and add photos') : priceOnly ? t('Save price') : t('Save draft')}
            </Button>
          </div>
        )}
      </form>

      {artwork && (
        <Card className='mb-6'>
          {artwork.editable && (
            <>
              <h2 className='text-xl font-semibold'>{t('Send for review')}</h2>
              <p className='mt-1 text-sm text-ink-muted'>
                {t('Our team checks every artwork before it goes on sale. While we check it you cannot change it, but you can take it back.')}
              </p>
              {!agreementCurrent && (
                <p className='mt-3 flex items-start gap-2 text-sm text-warning-text'>
                  <FiAlertTriangle aria-hidden className='mt-0.5 shrink-0' />
                  <span>{t('Please accept the new Artist Agreement first.')} <Link href='/artist/agreement' className='font-medium underline'>{t('Read the agreement')}</Link></span>
                </p>
              )}
              {artwork.images.length === 0 && <p className='mt-3 text-sm text-warning-text'>{t('Add at least one photo of the artwork.')}</p>}
              <InputError message={pageErrors.submit} className='mt-2' />
              <Button className='mt-4' loading={busy} disabled={isDirty || artwork.images.length === 0 || !agreementCurrent}
                onClick={() => action('submit', t('Send this artwork for review? You cannot change it while we check it.'))}>
                {t('Send for review')}
              </Button>
              {isDirty && <p className='mt-2 text-xs text-ink-muted'>{t('Save your changes first.')}</p>}
            </>
          )}
          {artwork.status === 'pending_review' && (
            <Button variant='outline' loading={busy} onClick={() => action('withdraw', t('Take it back from review to change it?'))}>{t('Take back to change it')}</Button>
          )}
          {artwork.status === 'approved' && (
            <Button variant='outline' loading={busy} onClick={() => action('archive', t('Hide this artwork from the shop? You can put it back later.'))}>{t('Hide from the shop')}</Button>
          )}
          {artwork.status === 'archived' && (
            <Button loading={busy} onClick={() => action('restore')}>{t('Put back on sale')}</Button>
          )}
          {canDelete && (
            <div className={artwork.editable ? 'mt-6 border-t border-paper-200 pt-4' : 'mt-4'}>
              <button type='button' onClick={destroy} className='inline-flex items-center gap-2 text-sm font-medium text-danger-text hover:underline'>
                <FiTrash2 aria-hidden /> {t('Delete this artwork')}
              </button>
            </div>
          )}
        </Card>
      )}
    </div>
  )
}
