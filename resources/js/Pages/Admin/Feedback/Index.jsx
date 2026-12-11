import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { Alert, Button, Card, Empty, Image, Input, Rate, Segmented, Tag } from 'antd'
import { CheckOutlined, EyeInvisibleOutlined } from '@ant-design/icons'
import InputError from '../../../components/InputError'
import { useT } from '../../../lib/i18n'

const STATUS = { pending: ['Waiting for check', 'gold'], approved: ['Shown', 'green'], hidden: ['Hidden', 'red'], published: ['Answered', 'green'] }

/** Hide with a reason (the buyer is told the reason for a review). */
function Hide({ url }) {
  const { t } = useT()
  const [open, setOpen] = useState(false)
  const form = useForm({ reason: '' })
  if (!open) {
    return <Button danger icon={<EyeInvisibleOutlined />} onClick={() => setOpen(true)}>{t('Hide')}</Button>
  }
  return (
    <form className='mt-2 w-full space-y-2' onSubmit={(e) => { e.preventDefault(); form.post(url, { preserveScroll: true }) }}>
      <Input value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} maxLength={300}
        placeholder={t('Why? E.g. not about the artwork, insulting, advertising')} aria-label={t('Reason')} />
      <InputError message={form.errors.reason} />
      <div className='flex gap-2'>
        <Button danger htmlType='submit' loading={form.processing}>{t('Hide')}</Button>
        <Button onClick={() => setOpen(false)}>{t('Back')}</Button>
      </div>
    </form>
  )
}

function Where({ artwork }) {
  if (!artwork) return null
  return (
    <p className='text-xs text-ink-muted'>
      {artwork.url ? <Link href={artwork.url} className='hover:underline'>{artwork.title}</Link> : artwork.title} · {artwork.artist}
    </p>
  )
}

export default function FeedbackIndex({ tab, rows, pending }) {
  const { t, n, date } = useT()
  const { errors } = usePage().props
  const items = rows.data ?? []
  return (
    <div className='max-w-4xl'>
      <Head title={t('Reviews and questions')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Reviews and questions')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Reviews show only after a check here. Show honest reviews, good or bad; hide only what breaks the rules (insults, contact details, advertising, not about the artwork).')}</p>
      <Segmented className='mb-4' value={tab} onChange={(v) => router.get('/admin/feedback', v === 'pending' ? {} : { tab: v }, { preserveState: true })}
        options={[{ value: 'pending', label: `${t('To check')} (${n(pending)})` }, { value: 'approved', label: t('Shown') }, { value: 'hidden', label: t('Hidden') }, { value: 'questions', label: t('Questions') }]} />
      {(errors.review || errors.question) && <Alert className='mb-4' type='error' showIcon message={errors.review || errors.question} />}
      {items.length === 0 ? <Card><Empty description={t('Nothing here.')} /></Card> : items.map((r) => {
        const [label, color] = tab === 'questions' && r.status === 'pending' ? ['Waiting for the artist', 'gold'] : STATUS[r.status] ?? [r.status, 'default']
        return (
          <Card key={r.id} size='small' className='mb-3'>
            <div className='flex flex-wrap items-center gap-2'>
              {tab !== 'questions' && <Rate disabled value={r.rating} className='text-sm' />}
              <Tag color={color}>{t(label)}</Tag>
              <span className='font-medium'>{r.name}</span>
              {r.verified && <Tag>{t('Bought it')}</Tag>}
              <span className='ml-auto text-xs text-ink-muted'>{date(r.at)}</span>
            </div>
            <Where artwork={r.artwork} />
            {tab === 'questions' ? (
              <>
                <p className='mt-2'><strong>{t('Q:')}</strong> {r.question}</p>
                {r.answer && <p className='mt-1'><strong>{t('A:')}</strong> {r.answer}</p>}
              </>
            ) : (
              <>
                {r.title && <p className='mt-2 font-semibold'>{r.title}</p>}
                <p className='mt-1 whitespace-pre-line'>{r.body}</p>
                {r.photos.length > 0 && (
                  <div className='mt-2 flex flex-wrap gap-2'>
                    <Image.PreviewGroup>{r.photos.map((src, k) => <Image key={k} src={src} width={72} height={72} className='rounded object-cover' alt='' />)}</Image.PreviewGroup>
                  </div>
                )}
                {r.reply && <p className='mt-2 rounded bg-paper-100 p-2 text-sm'><strong>{t('The artist replied')}:</strong> {r.reply}</p>}
              </>
            )}
            {r.hidden_reason && <p className='mt-2 text-sm text-ink-muted'>{t('Reason: :note', { note: r.hidden_reason })}{r.by && ` · ${t('by :name', { name: r.by })}`}</p>}
            <div className='mt-3 flex flex-wrap gap-2'>
              {tab !== 'questions' && r.status !== 'approved' && (
                <Button type='primary' icon={<CheckOutlined />} onClick={() => router.post(`/admin/feedback/reviews/${r.id}/approve`, {}, { preserveScroll: true })}>{t('Show it')}</Button>
              )}
              {tab !== 'questions' && r.status !== 'hidden' && <Hide url={`/admin/feedback/reviews/${r.id}/hide`} />}
              {tab === 'questions' && r.status !== 'hidden' && <Hide url={`/admin/feedback/questions/${r.id}/hide`} />}
            </div>
          </Card>
        )
      })}
      {rows.links?.length > 3 && (
        <div className='mt-4 flex flex-wrap gap-2'>
          {rows.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
        </div>
      )}
    </div>
  )
}
