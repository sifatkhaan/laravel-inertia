import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { FiCalendar, FiCheck, FiMapPin, FiX } from 'react-icons/fi'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Pagination from '../../components/ui/Pagination'
import { inputClass } from '../../components/FormField'
import InputError from '../../components/InputError'
import { useT } from '../../lib/i18n'
import { VIEWING_STATUS, localInput, when } from '../../lib/dealStatus'

function Answer({ viewing }) {
  const { t } = useT()
  const [mode, setMode] = useState(null)
  const confirm = useForm({ scheduled_at: localInput(viewing.preferred_at), place: '' })
  const decline = useForm({ reply: '' })
  if (mode === 'confirm') {
    return (
      <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); confirm.post(`/artist/viewings/${viewing.id}/confirm`, { preserveScroll: true }) }}>
        <label className='block text-sm font-medium'>{t('Date and time (Bangladesh time)')}
          <input type='datetime-local' required className={inputClass} value={confirm.data.scheduled_at} onChange={(e) => confirm.setData('scheduled_at', e.target.value)} />
        </label>
        <InputError message={confirm.errors.scheduled_at} />
        <label className='block text-sm font-medium'>{t('Place: your studio or a gallery, with the area')}
          <input type='text' required minLength={5} maxLength={300} className={inputClass} value={confirm.data.place} onChange={(e) => confirm.setData('place', e.target.value)} />
        </label>
        <InputError message={confirm.errors.place} />
        <p className='text-xs text-ink-muted'>{t('Only this customer sees the place. Phone numbers are hidden; talk in Messages if needed.')}</p>
        <div className='flex gap-2'>
          <Button type='submit' size='sm' variant='secondary' loading={confirm.processing}><FiCheck aria-hidden /> {t('Confirm')}</Button>
          <Button size='sm' variant='ghost' onClick={() => setMode(null)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  if (mode === 'decline') {
    return (
      <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); decline.post(`/artist/viewings/${viewing.id}/decline`, { preserveScroll: true }) }}>
        <input type='text' maxLength={500} className={inputClass} placeholder={t('A short reason (optional)')} value={decline.data.reply} onChange={(e) => decline.setData('reply', e.target.value)} />
        <div className='flex gap-2'>
          <Button type='submit' size='sm' variant='danger' loading={decline.processing}><FiX aria-hidden /> {t('Decline')}</Button>
          <Button size='sm' variant='ghost' onClick={() => setMode(null)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  return (
    <div className='mt-3 flex flex-wrap gap-2'>
      <Button size='sm' variant='secondary' onClick={() => setMode('confirm')}><FiCheck aria-hidden /> {t('Confirm a time and place')}</Button>
      <Button size='sm' variant='outline' onClick={() => setMode('decline')}>{t('Decline')}</Button>
    </div>
  )
}

export default function ArtistViewings({ viewings }) {
  const { t, locale } = useT()
  const { errors } = usePage().props
  const items = viewings.data ?? []
  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={t('Viewings')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Viewings')}</h1>
      <p className='mb-5 text-sm text-ink-muted'>{t('Customers who want to see your work in person. If they buy after seeing it, the sale still goes through Borno Bilash.')}</p>
      {errors.viewing && <Alert tone='danger' className='mb-4'>{errors.viewing}</Alert>}
      {items.length === 0 ? (
        <Card className='text-center text-ink-muted'><FiCalendar aria-hidden className='mx-auto mb-2 text-2xl' />{t('No viewing requests yet.')}</Card>
      ) : (
        <ul className='space-y-3'>
          {items.map((v) => {
            const [label, tone] = v.status === 'requested' ? ['Needs your answer', 'warning'] : VIEWING_STATUS[v.status] ?? [v.status, 'neutral']
            return (
              <li key={v.id}>
                <Card>
                  <div className='flex gap-3'>
                    {v.artwork?.image_url && <img src={v.artwork.image_url} alt='' className='h-16 w-12 shrink-0 rounded object-cover' />}
                    <div className='min-w-0 flex-1 text-sm'>
                      <Link href={v.artwork?.url ?? '#'} className='block truncate font-medium hover:underline'>{v.artwork?.title}</Link>
                      <p className='text-xs text-ink-muted'>{v.who}</p>
                      <p className='mt-1'><Badge tone={tone}>{t(label)}</Badge></p>
                      {v.status === 'confirmed'
                        ? <p className='mt-1'>{when(locale, v.scheduled_at)} · <FiMapPin aria-hidden className='inline' /> {v.place}</p>
                        : <p className='mt-1 text-ink-muted'>{t('Asked for :time.', { time: when(locale, v.preferred_at) })}</p>}
                      {v.note && <p className='mt-1 rounded bg-paper-100 p-2 text-xs'>{v.note}</p>}
                    </div>
                  </div>
                  {v.status === 'requested' && <Answer viewing={v} />}
                </Card>
              </li>
            )
          })}
        </ul>
      )}
      <Pagination links={viewings.links} className='mt-6' />
    </div>
  )
}
