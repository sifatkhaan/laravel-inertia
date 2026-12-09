import { Head, Link, router } from '@inertiajs/react'
import { Button, Card, Empty, Segmented, Tag } from 'antd'
import { CheckOutlined, WarningOutlined } from '@ant-design/icons'
import { useT } from '../../../lib/i18n'

/** Messages where someone tried to share contact details or take payment outside (step 3.9). */
export default function FlaggedMessages({ tab, open, markAfter, messages }) {
  const { t, n, date } = useT()
  const items = messages.data ?? []
  return (
    <div className='max-w-4xl'>
      <Head title={t('Flagged messages')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Flagged messages')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Phone numbers, emails, links or outside payment were hidden from the other side. Here you see what was really typed. People with :count or more are marked.', { count: n(markAfter) })}</p>
      <Segmented className='mb-4' value={tab} onChange={(v) => router.get('/admin/messages', v === 'open' ? {} : { tab: v }, { preserveState: true })}
        options={[{ value: 'open', label: `${t('To look at')} (${n(open)})` }, { value: 'reviewed', label: t('Looked at') }]} />
      {items.length === 0 ? <Card><Empty description={t('Nothing here.')} /></Card> : items.map((m) => (
        <Card key={m.id} size='small' className='mb-3'>
          <div className='flex flex-wrap items-center gap-2 text-sm'>
            <strong>{m.sender?.name}</strong>
            <span className='text-ink-muted'>{m.sender?.email}</span>
            <Tag color={m.from_artist ? 'purple' : 'blue'}>{t(m.from_artist ? 'Artist' : 'Customer')}</Tag>
            {m.sender && m.sender.flags >= markAfter && <Tag color='red' icon={<WarningOutlined />}>{t(':count flagged messages', { count: n(m.sender.flags) })}</Tag>}
            <span className='ml-auto text-xs text-ink-muted'>{date(m.at)}</span>
          </div>
          <p className='mt-1 text-xs text-ink-muted'>{t(':customer and :artist', { customer: m.customer, artist: m.artist })}{m.artwork && ` · ${m.artwork}`}</p>
          <div className='mt-2 grid gap-2 md:grid-cols-2'>
            <div className='rounded bg-danger-bg/40 p-2 text-sm'>
              <p className='mb-1 text-xs font-semibold text-danger-text'>{t('What was typed')}</p>
              <p className='whitespace-pre-line break-words'>{m.body}</p>
            </div>
            <div className='rounded bg-paper-100 p-2 text-sm'>
              <p className='mb-1 text-xs font-semibold text-ink-muted'>{t('What the other side saw')}</p>
              <p className='whitespace-pre-line break-words'>{m.masked}</p>
            </div>
          </div>
          {!m.reviewed_at && (
            <Button size='small' className='mt-2' icon={<CheckOutlined />} onClick={() => router.post(`/admin/messages/${m.id}/reviewed`, {}, { preserveScroll: true })}>{t('Looked at')}</Button>
          )}
        </Card>
      ))}
      {messages.links?.length > 3 && (
        <div className='mt-4 flex flex-wrap gap-2'>
          {messages.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
        </div>
      )}
    </div>
  )
}
