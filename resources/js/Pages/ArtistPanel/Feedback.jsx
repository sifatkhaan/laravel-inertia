import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { Image, Rate } from 'antd'
import { FiHelpCircle, FiStar } from 'react-icons/fi'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Pagination from '../../components/ui/Pagination'
import InputError from '../../components/InputError'
import { inputClass } from '../../components/FormField'
import { useT } from '../../lib/i18n'

function Artwork({ artwork }) {
  if (!artwork) return null
  return (
    <div className='mb-2 flex items-center gap-2 text-xs text-ink-muted'>
      {artwork.image_url && <img src={artwork.image_url} alt='' className='h-8 w-8 rounded object-cover' />}
      {artwork.url ? <Link href={artwork.url} className='truncate hover:underline'>{artwork.title}</Link> : <span className='truncate'>{artwork.title}</span>}
    </div>
  )
}

/** A reply under a review (shown on the artwork page), or an answer to a question. Can be changed later. */
function Write({ url, field, current, label }) {
  const { t } = useT()
  const [open, setOpen] = useState(!current)
  const form = useForm({ [field]: current ?? '' })
  if (!open) {
    return <Button size='sm' variant='ghost' onClick={() => setOpen(true)}>{t('Change')}</Button>
  }
  return (
    <form className='mt-2 space-y-2' onSubmit={(e) => { e.preventDefault(); form.post(url, { preserveScroll: true, onSuccess: () => setOpen(false) }) }}>
      <textarea rows={3} maxLength={1000} required aria-label={label} placeholder={label} className={inputClass}
        value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />
      <InputError message={form.errors[field]} />
      <p className='text-xs text-ink-muted'>{t('Shown on the artwork page for everyone. Phone numbers and links are hidden.')}</p>
      <div className='flex gap-2'>
        <Button type='submit' size='sm' loading={form.processing}>{t('Save')}</Button>
        {current && <Button size='sm' variant='ghost' onClick={() => setOpen(false)}>{t('Back')}</Button>}
      </div>
    </form>
  )
}

function ReviewRow({ r }) {
  const { t, date } = useT()
  return (
    <Card>
      <Artwork artwork={r.artwork} />
      <div className='flex flex-wrap items-center gap-2 text-sm'>
        <Rate disabled value={r.rating} className='text-sm' />
        <span className='font-medium'>{r.name}</span>
        <span className='text-xs text-ink-muted'>{date(r.at)}</span>
      </div>
      {r.title && <p className='mt-2 font-semibold'>{r.title}</p>}
      <p className='mt-1 whitespace-pre-line text-sm'>{r.body}</p>
      {r.photos.length > 0 && (
        <div className='mt-2 flex flex-wrap gap-2'>
          <Image.PreviewGroup>{r.photos.map((src, k) => <Image key={k} src={src} width={64} height={64} className='rounded object-cover' alt={t('Photo from the buyer')} />)}</Image.PreviewGroup>
        </div>
      )}
      <div className='mt-3 border-t border-paper-200 pt-3'>
        {r.reply && <p className='mb-1 whitespace-pre-line rounded bg-paper-100 p-2 text-sm'><span className='font-medium'>{t('Your reply')}:</span> {r.reply}</p>}
        <Write url={`/artist/reviews/${r.id}/reply`} field='reply' current={r.reply} label={t('Reply to this review')} />
      </div>
    </Card>
  )
}

function QuestionRow({ q }) {
  const { t, date } = useT()
  const [setting, setSetting] = useState(false)
  return (
    <Card>
      <Artwork artwork={q.artwork} />
      <p className='text-sm'><span className='font-medium'>{q.name}</span> <span className='text-xs text-ink-muted'>· {date(q.at)}</span></p>
      <p className='mt-1 whitespace-pre-line'>{q.question}</p>
      <div className='mt-3 border-t border-paper-200 pt-3'>
        {q.status === 'pending' ? <Badge tone='warning'>{t('Needs your answer')}</Badge> : <p className='mb-1 whitespace-pre-line rounded bg-paper-100 p-2 text-sm'><span className='font-medium'>{t('Your answer')}:</span> {q.answer}</p>}
        <Write url={`/artist/questions/${q.id}/answer`} field='answer' current={q.answer} label={t('Your answer')} />
        {q.status === 'pending' && (setting ? (
          <div className='mt-2 flex flex-wrap items-center gap-2 text-xs'>
            <span>{t('Not shown, and not answered. Use this only for questions that are not about the artwork.')}</span>
            <Button size='sm' variant='danger' onClick={() => router.post(`/artist/questions/${q.id}/set-aside`, {}, { preserveScroll: true })}>{t('Set aside')}</Button>
            <Button size='sm' variant='ghost' onClick={() => setSetting(false)}>{t('Back')}</Button>
          </div>
        ) : <button type='button' className='mt-2 text-xs text-ink-muted underline' onClick={() => setSetting(true)}>{t('Not about the artwork?')}</button>)}
      </div>
    </Card>
  )
}

export default function Feedback({ tab, rows, waiting }) {
  const { t, n } = useT()
  const { errors } = usePage().props
  const items = rows.data ?? []
  const tabClass = (key) => `inline-flex items-center gap-2 rounded px-3 py-1.5 text-sm ${tab === key ? 'bg-sage-700 text-white' : 'bg-paper-100 hover:bg-paper-200'}`
  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={t('Reviews and questions')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Reviews and questions')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Reviews come from buyers who received your work, and show here once our team has checked them. Questions show on the artwork page once you answer.')}</p>
      <div className='mb-4 flex flex-wrap gap-2'>
        <Link href='/artist/feedback' className={tabClass('reviews')}><FiStar aria-hidden /> {t('Reviews')}</Link>
        <Link href='/artist/feedback?tab=questions' className={tabClass('questions')}><FiHelpCircle aria-hidden /> {t('Questions')}{waiting > 0 && ` (${n(waiting)})`}</Link>
      </div>
      {(errors.reply || errors.answer || errors.question) && <Alert tone='danger' className='mb-4'>{errors.reply || errors.answer || errors.question}</Alert>}
      {items.length === 0 ? (
        <Card className='text-center text-ink-muted'>{tab === 'reviews' ? t('No reviews yet.') : t('No questions yet.')}</Card>
      ) : (
        <ul className='space-y-3'>
          {items.map((row) => <li key={row.id}>{tab === 'reviews' ? <ReviewRow r={row} /> : <QuestionRow q={row} />}</li>)}
        </ul>
      )}
      <Pagination links={rows.links} className='mt-6' />
    </div>
  )
}
