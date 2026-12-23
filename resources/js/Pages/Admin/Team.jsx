import { Head, router, useForm } from '@inertiajs/react'
import { Button, Card, Empty, Input, Popconfirm } from 'antd'
import { useT } from '../../lib/i18n'

function Person({ person, children }) {
  const { t, date } = useT()
  return (
    <div className='flex flex-wrap items-center justify-between gap-2 border-b border-paper-200 py-3 last:border-0'>
      <div className='min-w-0'>
        <p className='font-medium'>{person.name}</p>
        <p className='break-all text-sm text-ink-muted'>{person.email}</p>
        <p className='text-xs text-ink-muted'>{person.last_login_at ? t('Last signed in :date', { date: date(person.last_login_at) }) : t('Has not signed in yet')}</p>
      </div>
      {children}
    </div>
  )
}

/** Moderators are added and removed here; admins are only listed. */
export default function Team({ admins = [], moderators = [] }) {
  const { t } = useT()
  const { data, setData, post, processing, errors, reset } = useForm({ email: '' })
  const add = (e) => {
    e.preventDefault()
    post('/admin/team', { preserveScroll: true, onSuccess: () => reset() })
  }
  return (
    <div className='max-w-3xl'>
      <Head title={t('Team')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Team')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('A moderator can check artworks, reviews, copyright reports and messages, and edit pages. They can\'t see orders, money or settings.')}</p>
      <Card title={t('Moderators')} className='mb-4'>
        {moderators.length === 0 && <Empty description={t('No moderators yet.')} />}
        {moderators.map((p) => (
          <Person key={p.id} person={p}>
            <Popconfirm title={t('Remove this moderator?')} description={t('Their account stays; only the admin panel closes.')} okText={t('Remove')} cancelText={t('Cancel')}
              onConfirm={() => router.delete(`/admin/team/${p.id}`, { preserveScroll: true })}>
              <Button size='small' danger>{t('Remove')}</Button>
            </Popconfirm>
          </Person>
        ))}
        <form onSubmit={add} className='mt-4'>
          <label className='block text-sm'>
            <span className='mb-1 block font-medium'>{t('Add a moderator by email')}</span>
            <div className='flex flex-wrap gap-2'>
              <Input type='email' required className='min-w-0 flex-1' value={data.email} onChange={(e) => setData('email', e.target.value)} />
              <Button type='primary' htmlType='submit' loading={processing}>{t('Add')}</Button>
            </div>
          </label>
          <p className='mt-1 text-xs text-ink-muted'>{t('The person needs an account here with a verified email.')}</p>
          {errors.email && <p role='alert' className='mt-1 text-sm text-danger-text'>{errors.email}</p>}
        </form>
      </Card>
      <Card title={t('Admins')}>
        {admins.map((p) => <Person key={p.id} person={p} />)}
        <p className='mt-3 text-xs text-ink-muted'>{t('Admins can do everything, money included, so they are not added from the website.')}</p>
      </Card>
    </div>
  )
}
