import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { Alert, Avatar, Button, Card, Descriptions, Image, Input, Segmented, Tag } from 'antd'
import { useState } from 'react'
import { FiAlertTriangle, FiArrowLeft, FiExternalLink } from 'react-icons/fi'
import ModelViewer from '../../../components/ModelViewer'
import SpinViewer from '../../../components/SpinViewer'
import { useT } from '../../../lib/i18n'
import { KIND_LABELS } from './Index'

const STATUS = {
  draft: ['Draft', 'default'],
  pending_review: ['Waiting for review', 'blue'],
  changes_requested: ['Changes asked', 'gold'],
  approved: ['Approved', 'green'],
  rejected: ['Rejected', 'red'],
  archived: ['Hidden by the artist', 'default'],
}
const SURFACES = { paper: 'Paper', canvas: 'Canvas', board: 'Board', wood: 'Wood', metal: 'Metal', other: 'Other' }
const VIDEO_TITLES = { artwork: 'Video of the artwork', making: 'Making-of video', packaging: 'Packaging video' }
const DECISIONS = { approved: 'Approved', changes_requested: 'Changes asked', rejected: 'Rejected' }

/** Ready-made sentences for the most common notes; the reviewer can change them. */
const REASONS = [
  'The photos are blurry or too dark. Please take them again in daylight.',
  'Part of the artwork is cut off in the photos. Please show the whole piece.',
  'Please add a photo of the back and a close-up of the signature.',
  'The size or details do not match the photos. Please check them.',
  'The description is too short. Please tell buyers more about the work.',
  'The price seems far from similar works. Please check it.',
]

function CopyWarnings({ copies }) {
  const { t, n } = useT()
  if (!copies.length) return null
  const others = copies.filter((c) => !c.same_artist)

  return (
    <Alert type={others.length ? 'error' : 'warning'} showIcon icon={<FiAlertTriangle />} className='mb-6'
      message={others.length ? t('A photo looks like another artist’s artwork') : t('A photo looks like another artwork by the same artist')}
      description={(
        <div>
          <p className='mb-3'>{t('Compare them before deciding. A small number means more alike (0 = the same picture).')}</p>
          <ul className='space-y-2'>
            {copies.map((c) => (
              <li key={c.artwork_id} className='flex items-center gap-3'>
                <span className='h-12 w-12 shrink-0 overflow-hidden rounded bg-paper-200'>
                  {c.thumb && <img src={c.thumb} alt='' className='h-full w-full object-cover' />}
                </span>
                <span className='min-w-0 text-sm'>
                  <span className='block'>
                    {c.url ? <Link href={c.url} className='font-medium underline'>{c.title ?? `#${c.artwork_id}`}</Link> : c.title}
                    {' · '}{c.artist}{c.same_artist && ` (${t('same artist')})`}
                  </span>
                  <span className='block text-xs text-ink-muted'>
                    {t('Like photo :photo · difference :distance', { photo: n(c.photo), distance: n(c.distance) })}
                    {c.status && ` · ${t(STATUS[c.status]?.[0] ?? c.status)}`}
                  </span>
                </span>
              </li>
            ))}
          </ul>
        </div>
      )} />
  )
}

function Decision({ artwork }) {
  const { t } = useT()
  const [choice, setChoice] = useState('approve')
  const form = useForm({ note: '', reason: '' })
  const base = `/admin/reviews/${artwork.id}`
  const needsReason = choice !== 'approve'
  const addReason = (text) => form.setData('reason', form.data.reason ? `${form.data.reason}\n${t(text)}` : t(text))

  const submit = (e) => {
    e.preventDefault()
    const url = { approve: `${base}/approve`, changes: `${base}/changes`, reject: `${base}/reject` }[choice]
    form.transform((data) => (choice === 'approve' ? { note: data.note } : { reason: data.reason }))
    form.post(url, { preserveScroll: true })
  }

  return (
    <Card title={t('Your decision')} className='mb-6'>
      <form onSubmit={submit} className='space-y-4'>
        <Segmented block value={choice} onChange={setChoice}
          options={[['approve', 'Approve'], ['changes', 'Ask for changes'], ['reject', 'Reject']].map(([value, label]) => ({
            value, label: <span className='block whitespace-normal py-1 leading-snug'>{t(label)}</span>,
          }))} />
        {choice === 'approve' && (
          <label className='block'>
            <span className='mb-1 block text-sm text-ink-muted'>{t('Note to the artist (optional)')}</span>
            <Input.TextArea rows={3} maxLength={1000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
          </label>
        )}
        {needsReason && (
          <div>
            <span className='mb-1 block text-sm text-ink-muted'>
              {choice === 'changes' ? t('What should the artist change? They will see this.') : t('Why is it rejected? The artist will see this.')}
            </span>
            <Input.TextArea rows={5} maxLength={2000} value={form.data.reason} status={form.errors.reason && 'error'}
              onChange={(e) => form.setData('reason', e.target.value)} />
            {form.errors.reason && <span className='mt-1 block text-sm text-danger-text'>{form.errors.reason}</span>}
            <div className='mt-2 flex flex-wrap gap-1.5'>
              {REASONS.map((text) => (
                <button key={text} type='button' onClick={() => addReason(text)}
                  className='rounded-full border border-paper-300 bg-white px-2.5 py-1 text-left text-xs text-ink hover:border-sage-400'>
                  + {t(text)}
                </button>
              ))}
            </div>
          </div>
        )}
        {form.errors.decision && <Alert type='error' showIcon message={form.errors.decision} />}
        <Button htmlType='submit' type='primary' danger={choice === 'reject'} block size='large' loading={form.processing}>
          {choice === 'approve' ? t('Approve and put on sale') : choice === 'changes' ? t('Send back for changes') : t('Reject')}
        </Button>
        <p className='text-xs text-ink-muted'>{t('The artist gets an email. Then the next artwork waiting opens.')}</p>
      </form>
    </Card>
  )
}

export default function ReviewShow({ artwork, artist, copies, history }) {
  const { t, n, taka, date } = useT()
  const { flash } = usePage().props
  const [photo, setPhoto] = useState(0)
  const title = artwork.title_bn || artwork.title_en
  const unit = artwork.size.unit === 'inch' ? t('inch') : t('cm')
  const size = [artwork.size.width, artwork.size.height, artwork.size.depth].filter((v) => v !== null && v !== undefined)
    .map((v) => n(Number(v))).join(' × ')
  const yes = (value) => (value ? t('Yes') : t('No'))

  return (
    <div>
      <Head title={t('Review: :title', { title })} />
      <Link href='/admin/reviews' className='mb-4 inline-flex items-center gap-2 text-sm text-ink-muted hover:text-ink'>
        <FiArrowLeft aria-hidden /> {t('Artwork reviews')}
      </Link>
      <div className='mb-6 flex flex-wrap items-center gap-3'>
        <h1 className='text-3xl font-semibold sm:text-4xl'>{title}</h1>
        <Tag color={STATUS[artwork.status]?.[1]}>{t(STATUS[artwork.status]?.[0] ?? artwork.status)}</Tag>
        {artwork.public_url && (
          <a href={artwork.public_url} target='_blank' rel='noreferrer' className='inline-flex items-center gap-1 text-sm text-sage-700 underline'>
            {t('See it in the shop')} <FiExternalLink aria-hidden />
          </a>
        )}
      </div>

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}
      <CopyWarnings copies={copies} />

      <div className='grid gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]'>
        <div className='min-w-0'>
          <Card title={t('Photos (:count)', { count: n(artwork.photos.length) })} className='mb-6'>
            {artwork.photos.length > 0 ? (
              <>
                <div className='flex justify-center rounded bg-paper-200 p-3'>
                  {artwork.photos[photo]?.large
                    ? <Image src={artwork.photos[photo].large} alt={t('Photo :number', { number: n(photo + 1) })} className='max-h-[70vh] object-contain' />
                    : <p className='p-10 text-ink-muted'>{t('Image is being prepared…')}</p>}
                </div>
                {artwork.photos.length > 1 && (
                  <div className='mt-3 flex flex-wrap gap-2'>
                    {artwork.photos.map((p, i) => (
                      <button key={p.id} type='button' onClick={() => setPhoto(i)} aria-pressed={i === photo}
                        aria-label={t('Show image :number', { number: n(i + 1) })}
                        className={`h-16 w-16 overflow-hidden rounded border-2 ${i === photo ? 'border-sage-600' : 'border-transparent opacity-70'}`}>
                        {p.thumb && <img src={p.thumb} alt='' className='h-full w-full object-cover' />}
                      </button>
                    ))}
                  </div>
                )}
              </>
            ) : <p className='text-ink-muted'>{t('No photos.')}</p>}
          </Card>

          {artwork.videos.length > 0 && (
            <Card title={t('Videos')} className='mb-6'>
              <div className='space-y-6'>
                {artwork.videos.map((v) => (
                  <div key={v.id}>
                    <p className='mb-2 font-medium'>{t(VIDEO_TITLES[v.kind] ?? v.kind)}</p>
                    {v.status === 'ready'
                      ? <video controls preload='none' poster={v.poster} className='max-h-[60vh] w-full rounded bg-ink'><source src={v.url} type='video/mp4' /></video>
                      : <Tag color={v.status === 'failed' ? 'red' : 'blue'}>{v.status === 'failed' ? t('Could not be prepared') : t('Still being prepared')}</Tag>}
                  </div>
                ))}
              </div>
            </Card>
          )}

          {artwork.spin_count > 0 && (
            <Card title={t('360° view (:count photos)', { count: n(artwork.spin_count) })} className='mb-6'>
              {artwork.spin.length ? <SpinViewer frames={artwork.spin} alt={title} /> : <p className='text-ink-muted'>{t('Not complete or still being prepared.')}</p>}
            </Card>
          )}

          {artwork.model_url && (
            <Card title={t('3D model')} className='mb-6'>
              <ModelViewer src={artwork.model_url} alt={title} height='420px' />
            </Card>
          )}

          <Card title={t('Description')} className='mb-6'>
            {artwork.title_en && <p className='mb-2 text-sm text-ink-muted'>{t('English title')}: {artwork.title_en}</p>}
            {artwork.description_bn && <p className='mb-4 whitespace-pre-line'>{artwork.description_bn}</p>}
            {artwork.description_en && <p className='mb-4 whitespace-pre-line'>{artwork.description_en}</p>}
            {artwork.story && (
              <>
                <p className='mb-1 font-medium'>{t('The story behind it')}</p>
                <p className='whitespace-pre-line'>{artwork.story}</p>
              </>
            )}
          </Card>
        </div>

        <div className='min-w-0'>
          {artwork.own && <Alert type='info' showIcon className='mb-6' message={t('This is your own artwork. Another team member must review it.')} />}
          {artwork.status === 'pending_review' && !artwork.own && <Decision artwork={artwork} />}
          {artwork.reason && artwork.status !== 'pending_review' && (
            <Alert type='warning' showIcon className='mb-6' message={t('Reason given')} description={<span className='whitespace-pre-line'>{artwork.reason}</span>} />
          )}

          {artist && (
            <Card className='mb-6'>
              <div className='flex items-center gap-3'>
                <Avatar src={artist.photo} size={48}>{artist.name?.[0]}</Avatar>
                <div>
                  <p className='font-semibold'>{artist.name}</p>
                  <p className='text-xs text-ink-muted'>
                    {t(':approved approved · :rejected rejected', { approved: n(artist.approved_artworks), rejected: n(artist.rejected_artworks) })}
                  </p>
                </div>
              </div>
            </Card>
          )}

          <Card title={t('Details')} className='mb-6'>
            <Descriptions column={1} size='small' items={[
              { key: 'category', label: t('Category'), children: artwork.category ?? '—' },
              { key: 'kind', label: t('Kind of work'), children: t(KIND_LABELS[artwork.kind] ?? artwork.kind ?? '—') },
              { key: 'surface', label: t('Surface'), children: artwork.surface ? t(SURFACES[artwork.surface] ?? artwork.surface) : '—' },
              { key: 'materials', label: t('Medium'), children: artwork.materials.length ? artwork.materials.join(', ') : '—' },
              { key: 'style', label: t('Style'), children: artwork.styles.length ? artwork.styles.join(', ') : '—' },
              { key: 'subject', label: t('Subject'), children: artwork.subjects.length ? artwork.subjects.join(', ') : '—' },
              { key: 'size', label: t('Size'), children: size ? `${size} ${unit}` : '—' },
              { key: 'weight', label: t('Weight'), children: artwork.weight_kg ? `${n(Number(artwork.weight_kg))} ${t('kg')}` : '—' },
              { key: 'year', label: t('Year made'), children: artwork.year_created ? n(artwork.year_created, { useGrouping: false }) : '—' },
              { key: 'framed', label: t('Framed'), children: yes(artwork.is_framed) },
              { key: 'fragile', label: t('Fragile'), children: yes(artwork.is_fragile) },
              { key: 'ship', label: t('Ready to send in'), children: artwork.ready_to_ship_days ? t(':count days', { count: n(artwork.ready_to_ship_days) }) : '—' },
              { key: 'color', label: t('Main colour'), children: artwork.color ? <span className='inline-flex items-center gap-2'><span className='h-4 w-4 rounded border' style={{ background: artwork.color }} />{artwork.color_family}</span> : '—' },
            ]} />
          </Card>

          <Card title={t('Price')} className='mb-6'>
            <Descriptions column={1} size='small' items={[
              { key: 'price', label: t('Price'), children: artwork.price !== null ? taka(artwork.price) : '—' },
              { key: 'compare', label: t('Earlier price'), children: artwork.compare_at_price ? taka(artwork.compare_at_price) : '—' },
              ...(artwork.earning ? [
                { key: 'commission', label: t('Our commission'), children: `${taka(artwork.earning.commission)} (${n(artwork.earning.rate)}%)` },
                { key: 'earning', label: t('Artist gets'), children: taka(artwork.earning.earning) },
              ] : []),
            ]} />
          </Card>

          <Card title={t('History')} className='mb-6'>
            <ul className='space-y-2 text-sm'>
              {artwork.submitted_at && <li>{t('Sent for review on :date', { date: date(artwork.submitted_at) })}</li>}
              {history.filter((h) => h.decision).map((h, i) => (
                <li key={i}>
                  <span className='font-medium'>{t(DECISIONS[h.decision] ?? h.decision)}</span>
                  {' · '}{h.by ?? t('System')}{' · '}{date(h.at)}
                  {h.message && <span className='block whitespace-pre-line text-ink-muted'>{h.message}</span>}
                </li>
              ))}
              {!history.some((h) => h.decision) && <li className='text-ink-muted'>{t('No decisions yet.')}</li>}
            </ul>
          </Card>
        </div>
      </div>
    </div>
  )
}
