import { Head, Link, router } from '@inertiajs/react'
import { Button, Card, Empty, Segmented, Tag } from 'antd'
import { TOPICS } from '../../components/ContactForm'
import { useT } from '../../lib/i18n'

/** Messages from the Contact page. Answer by email, then mark them answered. */
export default function ContactMessages({ tab, counts, messages }) {
  const { t, n, date } = useT()
  const list = messages.data ?? []
  return (
    <div className='max-w-4xl'>
      <Head title={t('Contact messages')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Contact messages')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Sent from the Contact page. Reply by email, then mark the message as answered.')}</p>
      <Segmented className='mb-4' value={tab} onChange={(v) => router.get('/admin/contact', v === 'new' ? {} : { tab: v }, { preserveState: true })}
        options={[{ value: 'new', label: `${t('New')} (${n(counts.new)})` }, { value: 'handled', label: `${t('Answered')} (${n(counts.handled)})` }]} />
      {list.length === 0 ? <Card><Empty description={t('No messages here.')} /></Card> : (
        <div className='space-y-3'>
          {list.map((m) => (
            <Card key={m.id} size='small'>
              <div className='flex flex-wrap items-baseline justify-between gap-2'>
                <p className='font-semibold'>{m.name} {m.member && <Tag>{t('Has an account')}</Tag>} <Tag color='blue'>{t(TOPICS[m.topic] ?? m.topic)}</Tag></p>
                <span className='text-xs text-ink-muted'>{date(m.created_at)}</span>
              </div>
              <p className='text-sm'>
                <a className='underline' href={`mailto:${m.email}`}>{m.email}</a>
                {m.phone && <> · <a className='underline' href={`tel:${m.phone}`}>{m.phone}</a></>}
              </p>
              {/* Shown as plain text, never as HTML. */}
              <p className='mt-2 whitespace-pre-line break-words text-sm'>{m.message}</p>
              <div className='mt-3'>
                {tab === 'new'
                  ? <Button size='small' onClick={() => router.post(`/admin/contact/${m.id}/handled`, {}, { preserveScroll: true })}>{t('Mark as answered')}</Button>
                  : <span className='text-xs text-ink-muted'>{t('Answered by :name, :date', { name: m.handled_by ?? '—', date: m.handled_at ? date(m.handled_at) : '' })}</span>}
              </div>
            </Card>
          ))}
        </div>
      )}
      {messages.links?.length > 3 && (
        <div className='mt-4 flex flex-wrap gap-2'>
          {messages.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
        </div>
      )}
    </div>
  )
}
