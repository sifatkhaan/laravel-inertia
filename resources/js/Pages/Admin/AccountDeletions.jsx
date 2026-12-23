import { Head, router, usePage } from '@inertiajs/react'
import { Button, Card, Empty, Popconfirm } from 'antd'
import { useT } from '../../lib/i18n'

const WHY = {
  staff: 'This person is on the team. Remove them from the team first.',
  artist: 'This is an artist: their sold work, earnings and ID papers have to be sorted out by hand first.',
  orders: 'An order is still open, or can still be returned.',
  returns: 'A return is still open.',
  refunds: 'A refund is still to be sent.',
  commissions: 'A custom artwork request or its advance is still open.',
}

/** People who asked for their account to be deleted. */
export default function AccountDeletions({ open = [], done = [] }) {
  const { t, n, date } = useT()
  const { errors } = usePage().props
  return (
    <div className='max-w-3xl'>
      <Head title={t('Account deletion')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Account deletion')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Deleting removes the name, email, phone, addresses, saved artworks and messages to the team. Order, payment and refund records stay for the accounts. It can\'t be undone.')}</p>
      {errors?.request && <p role='alert' className='mb-4 text-sm text-danger-text'>{errors.request}</p>}
      {open.length === 0 && <Card><Empty description={t('No requests.')} /></Card>}
      <div className='space-y-3'>
        {open.map((r) => (
          <Card key={r.id} size='small'>
            <p className='font-semibold'>{r.name}</p>
            <p className='break-all text-sm text-ink-muted'>{r.email}</p>
            <p className='text-xs text-ink-muted'>{t('Asked on :date', { date: date(r.asked_at) })}</p>
            {r.blockers.length > 0 ? (
              <ul className='mt-2 list-disc pl-5 text-sm text-warning-text'>{r.blockers.map((b) => <li key={b}>{t(WHY[b] ?? b)}</li>)}</ul>
            ) : (
              <Popconfirm title={t('Delete this account for good?')} okText={t('Delete')} cancelText={t('Cancel')} okButtonProps={{ danger: true }}
                onConfirm={() => router.post(`/admin/account-deletions/${r.id}/erase`, {}, { preserveScroll: true })}>
                <Button size='small' danger className='mt-2'>{t('Delete the account')}</Button>
              </Popconfirm>
            )}
          </Card>
        ))}
      </div>
      {done.length > 0 && (
        <Card size='small' title={t('Deleted')} className='mt-6'>
          {done.map((r) => <p key={r.id} className='text-sm text-ink-muted'>{t('Account :id, by :name, :date', { id: n(r.account), name: r.by ?? '—', date: r.at ? date(r.at) : '' })}</p>)}
        </Card>
      )}
    </div>
  )
}
