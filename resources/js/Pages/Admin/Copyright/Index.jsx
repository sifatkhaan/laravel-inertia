import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { Alert, Button, Card, Checkbox, Empty, Input, Segmented, Tag } from 'antd'
import { CheckOutlined, CloseOutlined, SearchOutlined } from '@ant-design/icons'
import InputError from '../../../components/InputError'
import { useT } from '../../../lib/i18n'

const STATUS = { open: ['New', 'gold'], investigating: ['Being looked into', 'blue'], upheld: ['Taken down', 'red'], dismissed: ['Closed, not taken down', 'default'] }
const ACTION = { taken_down: 'Artwork taken down', suspended: 'Artwork taken down and artist suspended' }

/** Uphold (take it down, maybe suspend the artist) or dismiss, both with a note the reporter reads. */
function Decide({ report, canSuspend }) {
  const { t } = useT()
  const [mode, setMode] = useState(null)
  const form = useForm({ note: '', suspend: false })
  if (!mode) {
    return (
      <div className='flex flex-wrap gap-2'>
        {report.status === 'open' && <Button icon={<SearchOutlined />} onClick={() => router.post(`/admin/copyright/${report.id}/investigate`, {}, { preserveScroll: true })}>{t('I am looking into it')}</Button>}
        <Button danger icon={<CheckOutlined />} onClick={() => setMode('uphold')}>{t('It is a copy: take it down')}</Button>
        <Button icon={<CloseOutlined />} onClick={() => setMode('dismiss')}>{t('Not a copy: close')}</Button>
      </div>
    )
  }
  return (
    <form className='space-y-2' onSubmit={(e) => { e.preventDefault(); form.post(`/admin/copyright/${report.id}/${mode}`, { preserveScroll: true }) }}>
      <p className='text-sm font-medium'>{mode === 'uphold' ? t('The artwork leaves the shop for good. The artist and the reporter get this note.') : t('The reporter gets this note.')}</p>
      <Input.TextArea rows={3} maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)}
        placeholder={t('What did you find?')} aria-label={t('Note')} />
      <InputError message={form.errors.note} />
      {mode === 'uphold' && canSuspend && (
        <Checkbox checked={form.data.suspend} onChange={(e) => form.setData('suspend', e.target.checked)}>{t('Also suspend the artist (all their work leaves the shop)')}</Checkbox>
      )}
      <div className='flex gap-2'>
        <Button htmlType='submit' type='primary' danger={mode === 'uphold'} loading={form.processing}>{mode === 'uphold' ? t('Take it down') : t('Close the report')}</Button>
        <Button onClick={() => setMode(null)}>{t('Back')}</Button>
      </div>
    </form>
  )
}

export default function CopyrightIndex({ tab, rows, open, canSuspend }) {
  const { t, n, date } = useT()
  const { errors } = usePage().props
  const items = rows.data ?? []
  return (
    <div className='max-w-4xl'>
      <Head title={t('Copyright reports')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Copyright reports')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Compare the artwork with the reporter’s proof (earlier posts, photos, dates). If you are not sure, ask the artist for their own proof first. Never tell the artist who reported.')}</p>
      <Segmented className='mb-4' value={tab} onChange={(v) => router.get('/admin/copyright', v === 'open' ? {} : { tab: v }, { preserveState: true })}
        options={[{ value: 'open', label: `${t('New')} (${n(open)})` }, { value: 'investigating', label: t('Being looked into') }, { value: 'closed', label: t('Closed') }]} />
      {errors.report && <Alert className='mb-4' type='error' showIcon message={errors.report} />}
      {items.length === 0 ? <Card><Empty description={t('Nothing here.')} /></Card> : items.map((r) => {
        const [label, color] = STATUS[r.status] ?? [r.status, 'default']
        return (
          <Card key={r.id} size='small' className='mb-3'>
            <div className='flex flex-wrap items-center gap-2'>
              <span className='font-mono text-sm'>{r.number}</span>
              <Tag color={color}>{t(label)}</Tag>
              {r.others > 0 && <Tag color='orange'>{t(':count other reports on this artwork', { count: n(r.others) })}</Tag>}
              <span className='ml-auto text-xs text-ink-muted'>{date(r.at)}</span>
            </div>
            {r.artwork && (
              <div className='mt-3 flex items-center gap-3'>
                {r.artwork.image_url && <img src={r.artwork.image_url} alt='' className='h-16 w-16 rounded object-cover' />}
                <div className='text-sm'>
                  {r.artwork.url ? <Link href={r.artwork.url} className='font-medium hover:underline'>{r.artwork.title}</Link> : <span className='font-medium'>{r.artwork.title}</span>}
                  <p className='text-ink-muted'>{r.artwork.artist}{r.artwork.artist_status === 'suspended' && ` · ${t('suspended')}`}</p>
                </div>
              </div>
            )}
            <div className='mt-3 rounded bg-paper-100 p-3 text-sm'>
              <p className='mb-1 text-xs text-ink-muted'>{r.name} · {r.email}{r.has_account ? ` · ${t('has an account')}` : ` · ${t('no account')}`}</p>
              <p className='whitespace-pre-line'>{r.claim}</p>
              {r.evidence_url && (
                <p className='mt-2 break-all'>{t('Proof link')}: <a href={r.evidence_url} target='_blank' rel='noopener noreferrer nofollow' className='underline'>{r.evidence_url}</a></p>
              )}
            </div>
            {r.note && <p className='mt-2 text-sm'><strong>{t('Note')}:</strong> {r.note}{r.by && ` · ${t('by :name', { name: r.by })}`}</p>}
            {r.action && ACTION[r.action] && <p className='mt-1 text-sm text-ink-muted'>{t(ACTION[r.action])}</p>}
            {r.status === 'investigating' && r.by && <p className='mt-1 text-xs text-ink-muted'>{t('Being looked into by :name', { name: r.by })}</p>}
            {['open', 'investigating'].includes(r.status) && <div className='mt-3'><Decide report={r} canSuspend={canSuspend} /></div>}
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
