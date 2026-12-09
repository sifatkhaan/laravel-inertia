import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { FiCheck, FiTag, FiX } from 'react-icons/fi'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Pagination from '../../components/ui/Pagination'
import { inputClass } from '../../components/FormField'
import { useT } from '../../lib/i18n'
import { OFFER_STATUS, when } from '../../lib/dealStatus'

function Answer({ offer }) {
  const { t } = useT()
  const [declining, setDeclining] = useState(false)
  const accept = useForm({})
  const decline = useForm({ note: '' })
  if (declining) {
    return (
      <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); decline.post(`/artist/offers/${offer.id}/reject`, { preserveScroll: true }) }}>
        <input type='text' maxLength={300} className={inputClass} placeholder={t('A short reason (optional), e.g. the lowest you can do')}
          value={decline.data.note} onChange={(e) => decline.setData('note', e.target.value)} />
        <div className='flex gap-2'>
          <Button type='submit' size='sm' variant='danger' loading={decline.processing}><FiX aria-hidden /> {t('Decline')}</Button>
          <Button size='sm' variant='ghost' onClick={() => setDeclining(false)}>{t('Back')}</Button>
        </div>
      </form>
    )
  }
  return (
    <div className='mt-3 flex flex-wrap gap-2'>
      <Button size='sm' variant='secondary' loading={accept.processing} onClick={() => accept.post(`/artist/offers/${offer.id}/accept`, { preserveScroll: true })}>
        <FiCheck aria-hidden /> {t('Accept')}
      </Button>
      <Button size='sm' variant='outline' onClick={() => setDeclining(true)}>{t('Decline')}</Button>
    </div>
  )
}

export default function ArtistOffers({ offers, minPercent }) {
  const { t, taka, n, locale } = useT()
  const { errors } = usePage().props
  const items = offers.data ?? []
  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={t('Offers')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Offers')}</h1>
      <p className='mb-5 text-sm text-ink-muted'>{t('Customers can offer from :percent% of your price. If you accept, they have two days to buy at that price; your commission is worked out on that price.', { percent: n(minPercent) })}</p>
      {errors.offer && <Alert tone='danger' className='mb-4'>{errors.offer}</Alert>}
      {items.length === 0 ? (
        <Card className='text-center text-ink-muted'><FiTag aria-hidden className='mx-auto mb-2 text-2xl' />{t('No offers yet.')}</Card>
      ) : (
        <ul className='space-y-3'>
          {items.map((o) => {
            const [label, tone] = o.status === 'pending' ? ['Needs your answer', 'warning'] : OFFER_STATUS[o.status] ?? [o.status, 'neutral']
            const off = Math.round((1 - o.amount / o.list_price) * 100)
            return (
              <li key={o.id}>
                <Card>
                  <div className='flex gap-3'>
                    {o.artwork?.image_url && <img src={o.artwork.image_url} alt='' className='h-16 w-12 shrink-0 rounded object-cover' />}
                    <div className='min-w-0 flex-1 text-sm'>
                      <Link href={o.artwork?.url ?? '#'} className='block truncate font-medium hover:underline'>{o.artwork?.title}</Link>
                      <p className='text-xs text-ink-muted'>{o.who} · {when(locale, o.created_at)}</p>
                      <p className='mt-1 flex flex-wrap items-center gap-2'>
                        <Badge tone={tone}>{t(label)}</Badge>
                        <strong>{taka(o.amount)}</strong>
                        <span className='text-xs text-ink-muted'>{t('your price :price (:percent% less)', { price: taka(o.list_price), percent: n(off) })}</span>
                      </p>
                      {o.note && <p className='mt-1 rounded bg-paper-100 p-2 text-xs'>{o.note}</p>}
                      {o.status === 'pending' && <p className='mt-1 text-xs text-warning-text'>{t('Answer by :time, or it ends.', { time: when(locale, o.expires_at) })}</p>}
                    </div>
                  </div>
                  {o.status === 'pending' && <Answer offer={o} />}
                </Card>
              </li>
            )
          })}
        </ul>
      )}
      <Pagination links={offers.links} className='mt-6' />
    </div>
  )
}
