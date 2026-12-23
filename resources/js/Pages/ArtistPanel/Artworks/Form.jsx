import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useEffect, useRef, useState } from 'react'
import { FiAlertTriangle, FiArrowLeft, FiBox, FiExternalLink, FiFilm, FiImage, FiRotateCw, FiX, FiStar, FiTrash2, FiUpload } from 'react-icons/fi'
import { TextAreaField } from '../../../components/ArtistApplication'
import FormField, { inputClass } from '../../../components/FormField'
import InputError from '../../../components/InputError'
import InputLabel from '../../../components/InputLabel'
import ModelViewer from '../../../components/ModelViewer'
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

/** How long a chosen video is, read by the browser before sending it (null if the browser can't tell). */
function durationOf(file) {
  return new Promise((resolve) => {
    const el = document.createElement('video')
    const url = URL.createObjectURL(file)
    const done = (value) => { URL.revokeObjectURL(url); resolve(value) }
    el.preload = 'metadata'
    el.onloadedmetadata = () => done(Number.isFinite(el.duration) ? el.duration : null)
    el.onerror = () => done(null)
    el.src = url
  })
}

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

const VIDEO_KINDS = {
  artwork: { title: 'Video of the artwork', hint: 'The artwork from all sides, in good light, so buyers see it as it really is.' },
  making: { title: 'Making-of video', hint: 'You at work on this piece: sketching, painting, carving.' },
  packaging: { title: 'Packaging video', hint: 'How you wrap and pack it, so buyers know it will arrive safe.' },
}

/**
 * Up to three videos, one of each kind. Each goes up in pieces; if the connection drops, choosing the same
 * file again carries on from the last piece the server has. One upload at a time.
 */
function Videos({ artwork, limits }) {
  const { t, n } = useT()
  const [uploading, setUploading] = useState(null)
  const videos = artwork.videos ?? {}
  const preparing = Object.values(videos).some((video) => video.status === 'processing')

  // While the server prepares a video, look again every few seconds.
  useEffect(() => {
    if (!preparing) return undefined
    const timer = setInterval(() => router.reload({ only: ['artwork'] }), 5000)
    return () => clearInterval(timer)
  }, [preparing])

  // Warn before leaving the page in the middle of an upload.
  useEffect(() => {
    if (!uploading) return undefined
    const warn = (e) => { e.preventDefault(); e.returnValue = '' }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [uploading])

  return (
    <Card className='mb-6'>
      <h2 className='text-xl font-semibold'>{t('Videos')} <span className='text-base font-normal text-ink-muted'>({t('optional')})</span></h2>
      <p className='mb-4 mt-1 text-sm text-ink-muted'>
        {t('Up to three, one of each kind. MP4 or MOV, up to :mb MB and :minutes minutes each, HD (720p) or better.', { mb: n(limits.video_mb), minutes: n(limits.video_minutes) })}
      </p>
      <div className='divide-y divide-paper-200'>
        {limits.video_kinds.map((kind) => (
          <VideoSlot key={kind} artwork={artwork} kind={kind} video={videos[kind]} limits={limits}
            busy={uploading !== null && uploading !== kind} onUploading={(on) => setUploading(on ? kind : null)} />
        ))}
      </div>
    </Card>
  )
}

function VideoSlot({ artwork, kind, video, limits, busy, onUploading }) {
  const { t, n } = useT()
  const input = useRef(null)
  const [progress, setProgress] = useState(null)
  const [error, setError] = useState(null)
  const canChange = artwork.editable
  const base = `/artist/artworks/${artwork.id}/video`
  const storeKey = `video-upload:${artwork.id}:${kind}`
  const label = VIDEO_KINDS[kind]

  const send = async (file) => {
    setError(null)
    const extension = (file.name.split('.').pop() || '').toLowerCase()
    if (!['mp4', 'mov'].includes(extension)) { setError(t('Use an MP4 or MOV video.')); return }
    if (file.size > limits.video_mb * 1024 * 1024) { setError(t('The video is too big. Use one smaller than :mb MB.', { mb: n(limits.video_mb) })); return }
    const seconds = await durationOf(file)
    if (seconds && seconds > limits.video_seconds + 0.5) { setError(t('The video is too long. Keep it under :minutes minutes.', { minutes: n(limits.video_minutes) })); return }

    const fingerprint = `${file.name}|${file.size}|${file.lastModified}`
    setProgress(0)
    onUploading(true)
    try {
      let upload = null
      let chunk = 0
      let received = 0
      const saved = JSON.parse(window.localStorage.getItem(storeKey) || 'null')
      if (saved?.fingerprint === fingerprint && Date.now() - saved.at < 20 * 3600 * 1000) {
        try {
          const { data } = await window.axios.get(`${base}/uploads/${saved.upload}`)
          ;({ upload, chunk } = saved)
          received = data.received
        } catch { /* gone: start again */ }
      }
      if (!upload) {
        const { data } = await window.axios.post(`${base}/uploads`, { size: file.size, extension, kind })
        ;({ upload, chunk, received } = data)
        window.localStorage.setItem(storeKey, JSON.stringify({ fingerprint, upload, chunk, at: Date.now() }))
      }
      setProgress((received / file.size) * 100)

      let done = false
      while (!done) {
        const body = new FormData()
        body.append('offset', received)
        body.append('chunk', file.slice(received, received + chunk), 'chunk')
        let data = null
        for (let attempt = 1; !data; attempt++) {
          try {
            ;({ data } = await window.axios.post(`${base}/uploads/${upload}`, body, {
              onUploadProgress: (e) => setProgress(((received + (e.loaded ?? 0)) / file.size) * 100),
            }))
          } catch (e) {
            const status = e.response?.status
            if (status === 409 && e.response.data?.received !== undefined) { data = { received: e.response.data.received, done: false }; break }
            const retry = !e.response || status === 409 || status === 429 || status >= 500
            if (!retry || attempt >= 6) throw e
            await wait(attempt * 2000)
          }
        }
        received = data.received
        done = data.done || received >= file.size
        setProgress((received / file.size) * 100)
      }
      window.localStorage.removeItem(storeKey)
      router.reload({ only: ['artwork'] })
    } catch (e) {
      const status = e.response?.status
      if (status === 404 || status === 422 || status === 403) window.localStorage.removeItem(storeKey)
      setError(e.response?.data?.message ?? t('The upload stopped. Check your connection, then choose the same video again to carry on.'))
    } finally {
      setProgress(null)
      onUploading(false)
    }
  }

  const remove = () => {
    if (window.confirm(t('Remove this video?'))) {
      router.delete(`${base}/${video.id}`, { preserveScroll: true })
    }
  }

  return (
    <section className='py-4 first:pt-0 last:pb-0' aria-labelledby={`video-${kind}`}>
      <h3 id={`video-${kind}`} className='font-semibold'>{t(label.title)}</h3>
      <p className='mb-3 text-sm text-ink-muted'>{t(label.hint)}</p>

      {progress !== null && (
        <Alert tone='info' className='mb-3'>
          <span className='block'>{t('Uploading video… :percent%', { percent: n(Math.floor(progress)) })}</span>
          <span className='mt-2 block h-2 overflow-hidden rounded bg-paper-200' aria-hidden>
            <span className='block h-full bg-sage-600 transition-all' style={{ width: `${progress}%` }} />
          </span>
          <span className='mt-2 block text-xs'>{t('Keep this page open until it finishes.')}</span>
        </Alert>
      )}
      {error && <Alert tone='danger' className='mb-3'>{error}</Alert>}

      {video?.status === 'processing' && (
        <Alert tone='info' className='mb-3'>{t('Your video is being prepared. This takes a few minutes; you can leave this page.')}</Alert>
      )}
      {video?.status === 'failed' && (
        <Alert tone='danger' className='mb-3'>{t('We could not prepare this video. Remove it and try another file.')}</Alert>
      )}
      {video?.status === 'ready' && (
        <video controls preload='none' poster={video.poster} playsInline controlsList='nodownload noremoteplayback' disablePictureInPicture
          onContextMenu={(e) => e.preventDefault()} className='mb-3 max-h-[60vh] w-full rounded bg-ink'>
          <source src={video.url} type='video/mp4' />
        </video>
      )}

      {canChange && (
        <div className='flex flex-wrap gap-3'>
          <input ref={input} type='file' accept='video/mp4,video/quicktime,.mp4,.mov' className='sr-only' tabIndex={-1} aria-hidden
            onChange={(e) => { const file = e.target.files?.[0]; e.target.value = ''; if (file) send(file) }} />
          <Button variant='outline' disabled={progress !== null || busy} onClick={() => input.current?.click()}>
            <FiFilm aria-hidden /> {video ? t('Choose another video') : t('Add a video')}
          </Button>
          {video && progress === null && (
            <Button variant='outline' onClick={remove} className='text-danger-text'>
              <FiTrash2 aria-hidden /> {t('Remove video')}
            </Button>
          )}
        </div>
      )}
      {busy && <p className='mt-2 text-xs text-ink-muted'>{t('Wait until the other video finishes uploading.')}</p>}
    </section>
  )
}

/** Sculptures and crafts: a 3D model (GLB) and/or 12-36 photos taken all around it for the 360° view. */
function ObjectMedia({ artwork, limits }) {
  const { t, n } = useT()
  const { errors } = usePage().props
  const modelInput = useRef(null)
  const spinInput = useRef(null)
  const [modelProgress, setModelProgress] = useState(null)
  const [spinProgress, setSpinProgress] = useState(null)
  const [spinError, setSpinError] = useState(null)
  const canChange = artwork.editable
  const frames = artwork.spin
  const room = limits.spin_max - frames.length
  const preparing = frames.some((frame) => !frame.url)

  useEffect(() => {
    if (!preparing) return undefined
    const timer = setInterval(() => router.reload({ only: ['artwork'] }), 4000)
    return () => clearInterval(timer)
  }, [preparing])

  const uploadModel = (file) => {
    setModelProgress(0)
    router.post(`/artist/artworks/${artwork.id}/model`, { model: file }, {
      forceFormData: true, preserveScroll: true,
      onProgress: (p) => setModelProgress(p?.percentage ?? 0),
      onFinish: () => setModelProgress(null),
    })
  }

  // In file-name order, which is the order the camera took them.
  const uploadSpin = async (files) => {
    setSpinError(null)
    const list = Array.from(files).sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true })).slice(0, room)
    for (let i = 0; i < list.length; i++) {
      setSpinProgress({ done: i, total: list.length })
      const failed = await new Promise((resolve) => {
        router.post(`/artist/artworks/${artwork.id}/spin`, { file: list[i] }, {
          forceFormData: true, preserveScroll: true, preserveState: true,
          onError: (errs) => resolve(errs.spin ?? errs.file ?? Object.values(errs)[0]),
          onSuccess: (page) => resolve(page.props.errors?.spin ?? null),
          onCancel: () => resolve(null),
        })
      })
      if (failed) { setSpinError(failed); break }
    }
    setSpinProgress(null)
  }

  return (
    <Card className='mb-6'>
      <h2 className='text-xl font-semibold'>{t('3D and 360° view')} <span className='text-base font-normal text-ink-muted'>({t('optional')})</span></h2>
      <p className='mb-4 mt-1 text-sm text-ink-muted'>{t('Let buyers turn your piece around. Add a 3D model, 360° photos, or both.')}</p>

      <section className='border-b border-paper-200 pb-5' aria-labelledby='model-3d'>
        <h3 id='model-3d' className='font-semibold'>{t('3D model')}</h3>
        <p className='mb-3 text-sm text-ink-muted'>{t('One GLB file (binary glTF) with the textures inside, up to :mb MB. Most 3D scanning apps can export it.', { mb: n(limits.model_mb) })}</p>
        {modelProgress !== null && <Alert tone='info' className='mb-3'>{t('Uploading… :percent%', { percent: n(Math.round(modelProgress)) })}</Alert>}
        {errors.model && <Alert tone='danger' className='mb-3'>{errors.model}</Alert>}
        {artwork.model && (
          <div className='mb-3 overflow-hidden rounded bg-paper-200'>
            <ModelViewer src={artwork.model.url} alt={artwork.title_bn || artwork.title_en} height='360px' />
          </div>
        )}
        {canChange && (
          <div className='flex flex-wrap gap-3'>
            <input ref={modelInput} type='file' accept='.glb,model/gltf-binary' className='sr-only' tabIndex={-1} aria-hidden
              onChange={(e) => { const file = e.target.files?.[0]; e.target.value = ''; if (file) uploadModel(file) }} />
            <Button variant='outline' disabled={modelProgress !== null} onClick={() => modelInput.current?.click()}>
              <FiBox aria-hidden /> {artwork.model ? t('Choose another model') : t('Add a 3D model')}
            </Button>
            {artwork.model && (
              <Button variant='outline' className='text-danger-text'
                onClick={() => window.confirm(t('Remove the 3D model?')) && router.delete(`/artist/artworks/${artwork.id}/model`, { preserveScroll: true })}>
                <FiTrash2 aria-hidden /> {t('Remove 3D model')}
              </Button>
            )}
          </div>
        )}
      </section>

      <section className='pt-5' aria-labelledby='spin-360'>
        <div className='flex flex-wrap items-baseline justify-between gap-2'>
          <h3 id='spin-360' className='font-semibold'>{t('360° photos')}</h3>
          <span className='text-sm text-ink-muted'>{t(':count of :max added', { count: n(frames.length), max: n(limits.spin_max) })}</span>
        </div>
        <p className='mb-3 text-sm text-ink-muted'>
          {t('Put the piece on a turntable or walk around it, and take :min to :max photos from the same height and distance, a few steps apart. Shorter side at least :px pixels.', { min: n(limits.spin_min), max: n(limits.spin_max), px: n(limits.spin_min_side, { useGrouping: false }) })}
        </p>
        {spinProgress && <Alert tone='info' className='mb-3'>{t('Uploading :done of :total…', { done: n(spinProgress.done + 1), total: n(spinProgress.total) })}</Alert>}
        {(spinError || errors.spin) && <Alert tone='danger' className='mb-3'>{spinError || errors.spin}</Alert>}
        {frames.length > 0 && frames.length < limits.spin_min && (
          <p className='mb-3 text-sm text-warning-text'>{t('Add :count more for the 360° view.', { count: n(limits.spin_min - frames.length) })}</p>
        )}
        {frames.length > 0 && (
          <ul className='mb-3 grid grid-cols-4 gap-2 sm:grid-cols-6'>
            {frames.map((frame, i) => (
              <li key={frame.id} className='relative aspect-square overflow-hidden rounded bg-paper-200'>
                {frame.url
                  ? <img src={frame.url} alt={t('Angle :number', { number: n(i + 1) })} className='h-full w-full object-cover' />
                  : <span className='flex h-full items-center justify-center text-[10px] text-ink-muted'>{t('Preparing…')}</span>}
                {canChange && (
                  <button type='button' aria-label={t('Remove angle :number', { number: n(i + 1) })}
                    onClick={() => router.delete(`/artist/artworks/${artwork.id}/spin/${frame.id}`, { preserveScroll: true })}
                    className='absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-white/90 text-xs text-danger-text shadow'>
                    <FiX aria-hidden />
                  </button>
                )}
              </li>
            ))}
          </ul>
        )}
        {canChange && (
          <div className='flex flex-wrap gap-3'>
            {room > 0 && (
              <>
                <input ref={spinInput} type='file' accept='image/jpeg,image/png,image/webp' multiple className='sr-only' tabIndex={-1} aria-hidden
                  onChange={(e) => { const files = e.target.files; uploadSpin(files); e.target.value = '' }} />
                <Button variant='outline' disabled={Boolean(spinProgress)} onClick={() => spinInput.current?.click()}>
                  <FiRotateCw aria-hidden /> {frames.length ? t('Add more photos') : t('Add 360° photos')}
                </Button>
              </>
            )}
            {frames.length > 0 && (
              <Button variant='outline' className='text-danger-text' disabled={Boolean(spinProgress)}
                onClick={() => window.confirm(t('Remove all 360° photos?')) && router.delete(`/artist/artworks/${artwork.id}/spin`, { preserveScroll: true })}>
                <FiTrash2 aria-hidden /> {t('Remove all')}
              </Button>
            )}
          </div>
        )}
      </section>
    </Card>
  )
}

/** "You get" at the typed price, worked out by the server (the same sums as a real sale). */
/** One print: add it, or change its price, copies and whether it is on sale (step 5.5). */
function PrintRow({ artworkId, print, onDone }) {
  const { t, n } = useT()
  const { data, setData, post, put, transform, processing, errors } = useForm({
    label: print?.label ?? '', price: print?.price ?? '', limited: print ? !!print.edition_size : false,
    edition_size: print?.edition_size ?? '', stock: print?.edition_size ? '' : (print?.stock ?? ''), is_active: print ? print.is_active : true,
  })
  const locked = print && print.sold > 0
  const submit = (e) => {
    e.preventDefault()
    const payload = { ...data, edition_size: data.limited ? Number(data.edition_size) || null : null, stock: data.limited ? null : Number(data.stock) || 0 }
    const opts = { preserveScroll: true, onSuccess: () => onDone?.() }
    transform(() => payload)
    print ? put(`/artist/artworks/${artworkId}/prints/${print.id}`, opts) : post(`/artist/artworks/${artworkId}/prints`, opts)
  }
  return (
    <form onSubmit={submit} className='rounded-md border border-paper-200 p-3' noValidate>
      <div className='grid gap-3 sm:grid-cols-2'>
        <FormField id={`label-${print?.id ?? 'new'}`} label={t('What it is')} hint={t('For example: A3 print on art paper')} value={data.label} onChange={(e) => setData('label', e.target.value)} error={errors.label} maxLength={60} />
        <FormField id={`price-${print?.id ?? 'new'}`} label={t('Price (৳)')} type='number' min='100' value={data.price} onChange={(e) => setData('price', e.target.value)} error={errors.price} />
      </div>
      <div className='mt-3 flex flex-wrap gap-4 text-sm'>
        <label className='flex items-center gap-2'><input type='radio' checked={!data.limited} disabled={locked} onChange={() => setData('limited', false)} /> {t('Open edition')}</label>
        <label className='flex items-center gap-2'><input type='radio' checked={data.limited} disabled={locked} onChange={() => setData('limited', true)} /> {t('Numbered (limited) edition')}</label>
      </div>
      <div className='mt-3 grid gap-3 sm:grid-cols-2'>
        {data.limited
          ? <FormField id={`size-${print?.id ?? 'new'}`} label={t('Copies in the edition')} hint={locked ? t('Fixed once a copy is sold.') : t('2 to 500. Each copy gets its own number.')} type='number' min='2' max='500' disabled={locked} value={data.edition_size} onChange={(e) => setData('edition_size', e.target.value)} error={errors.edition_size} />
          : <FormField id={`stock-${print?.id ?? 'new'}`} label={t('Copies you can send now')} type='number' min='0' max='1000' value={data.stock} onChange={(e) => setData('stock', e.target.value)} error={errors.stock} />}
        {print && <label className='flex items-center gap-2 self-end pb-2 text-sm'><input type='checkbox' checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} /> {t('On sale')}</label>}
      </div>
      {print?.edition_size && <p className='mt-2 text-xs text-ink-muted'>{t(':sold of :size sold', { sold: n(print.sold), size: n(print.edition_size) })}</p>}
      <InputError message={errors.print} className='mt-2' />
      <Button type='submit' size='sm' className='mt-3' loading={processing}>{print ? t('Save') : t('Add print')}</Button>
    </form>
  )
}

function Prints({ artwork }) {
  const { t } = useT()
  const [adding, setAdding] = useState(false)
  if (!artwork.can_have_prints) return null
  return (
    <Card className='mb-6'>
      <h2 className='text-xl font-semibold'>{t('Prints')}</h2>
      <p className='mt-1 mb-4 text-sm text-ink-muted'>{t('Sell printed copies of this artwork for less than the original. You print, pack and send them like any order; our commission is the same. A numbered edition gets a certificate with its copy number.')}</p>
      <div className='space-y-3'>
        {artwork.prints.map((p) => <PrintRow key={p.id} artworkId={artwork.id} print={p} />)}
        {adding
          ? <PrintRow artworkId={artwork.id} onDone={() => setAdding(false)} />
          : artwork.prints.length < artwork.max_prints && <Button variant='outline' size='sm' onClick={() => setAdding(true)}>{t('Add a print')}</Button>}
      </div>
    </Card>
  )
}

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

/** Pick up to `max` from a list of chips (materials, styles, subjects). */
function ChipChoice({ legend, hint, options, value, onChange, max, error }) {
  const full = max && value.length >= max
  return (
    <fieldset className='mb-4'>
      <legend className='mb-1 block text-sm font-medium text-ink'>{legend}</legend>
      {hint && <p className='mb-2 text-xs text-ink-muted'>{hint}</p>}
      <div className='flex flex-wrap gap-2'>
        {options.map((option) => {
          const on = value.includes(option.value)
          return (
            <button key={option.value} type='button' aria-pressed={on} disabled={!on && full}
              onClick={() => onChange(on ? value.filter((v) => v !== option.value) : [...value, option.value])}
              className={`rounded-full border px-3 py-1 text-sm disabled:opacity-40 ${on ? 'border-sage-600 bg-sage-50 text-sage-800' : 'border-paper-400 text-ink-muted hover:text-ink'}`}>
              {option.label}
            </button>
          )
        })}
      </div>
      <InputError message={error} className='mt-1' />
    </fieldset>
  )
}

export default function ArtworkForm({ artwork, categories, materials, styles = [], subjects = [], kinds, surfaces, limits, agreementCurrent }) {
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
    style_ids: artwork?.style_ids ?? [],
    subject_ids: artwork?.subject_ids ?? [],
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

      {artwork?.made_for_customer && <Alert tone='info' className='mb-6'>{t('Made for a customer’s custom request: only they can buy it, at the price you agreed. The price can’t be changed here.')}</Alert>}
      {artwork && <Photos artwork={artwork} limits={limits} />}
      {artwork && <Videos artwork={artwork} limits={limits} />}
      {artwork?.is_object && <ObjectMedia artwork={artwork} limits={limits} />}
      {artwork && <Prints artwork={artwork} />}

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
            {styles.length > 0 && (
              <ChipChoice legend={t('Style (optional)')} hint={t('Up to :count. Buyers can filter by it.', { count: n(limits.styles) })}
                options={styles} value={data.style_ids} max={limits.styles} onChange={(v) => setData('style_ids', v)}
                error={errors.style_ids ?? errors['style_ids.0']} />
            )}
            {subjects.length > 0 && (
              <ChipChoice legend={t('What it shows (optional)')} hint={t('Up to :count. Buyers can filter by it.', { count: n(limits.subjects) })}
                options={subjects} value={data.subject_ids} max={limits.subjects} onChange={(v) => setData('subject_ids', v)}
                error={errors.subject_ids ?? errors['subject_ids.0']} />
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
              <FormField id='ready_to_ship_days' type='number' inputMode='numeric' min={1} max={5} label={t('Ready to send in (days)')}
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
              {Object.values(artwork.videos ?? {}).some((v) => v.status === 'processing') && <p className='mt-3 text-sm text-warning-text'>{t('Your video is still being prepared. Please try again in a few minutes.')}</p>}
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
          {artwork.can_mark_sold && (
            <div className='mt-5 border-t border-paper-200 pt-4'>
              <h2 className='font-semibold'>{t('Sold it somewhere else?')}</h2>
              <p className='mt-1 text-sm text-ink-muted'>{t('If the original was sold outside this site, tell us right away, so nobody here orders a piece that is gone. Prints stay on sale.')}</p>
              <Button className='mt-3' variant='outline' loading={busy} onClick={() => action('sold-elsewhere', t('Mark the original as sold elsewhere? Buyers will see it as sold, and open offers on it end.'))}>{t('It was sold elsewhere')}</Button>
            </div>
          )}
          {artwork.sold_elsewhere && (
            <div className='mt-5 border-t border-paper-200 pt-4'>
              <p className='text-sm'>{t('You marked the original as sold elsewhere. Buyers see it as sold.')}</p>
              <Button className='mt-3' variant='outline' loading={busy}
                onClick={() => window.confirm(t('Is the original still with you? It can be bought here again.')) && router.delete(`/artist/artworks/${artwork.id}/sold-elsewhere`, { preserveScroll: true })}>
                {t('It is not sold after all')}
              </Button>
            </div>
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
