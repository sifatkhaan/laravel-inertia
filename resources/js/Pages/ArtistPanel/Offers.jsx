import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { FiCheck, FiTag, FiX } from 'react-icons/fi'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import InputError from '../../components/InputError'
import Pagination from '../../components/ui/Pagination'
import { inputClass } from '../../components/FormField'
import { useT } from '../../lib/i18n'
import { OFFER_STATUS, when } from '../../lib/dealStatus'

/** The artist's one final price: above the customer's offer, below the artwork's price. */
function Counter({ offer, onBack }) {
  const { t, taka } = useT()
  const form = useForm({ counter_amount: '', note: '' })
  const min = Math.floor(offer.amount) + 1
  const max = Math.ceil(offer.list_price) - 1
  return (
    <form className='mt-3 space-y-2' onSubmit={(e) => { e.preventDefault(); form.post(`/artist/offers/${offer.id}/counter`, { preserveScroll: true }) }}>
      <Alert tone='warning'>{t('You can send only one final price for this piece. The customer can then only accept or decline it, and can\'t make another offer on it.')}</Alert>
      <label className='block text-sm font-medium' htmlFor={`counter-${offer.id}`}>{t('Your final price (:min to :max)', { min: taka(min), max: taka(max) })}</label>
      <input id={`counter-${offer.id}`} type='number' inputMode='numeric' min={min} max={max} step={1} required className={inputClass}
        value={form.data.counter_amount} onChange={(e) => form.setData('counter_amount', e.target.value)} />
      <InputError message={form.errors.counter_amount} />
      <input type='text' maxLength={300} className={inputClass} aria-label={t('A short note (optional)')} placeholder={t('A short note (optional)')}
        value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
      <div className='flex flex-wrap gap-2'>
        <Button type='submit' size='sm' loading={form.processing}><FiTag aria-hidden /> {t('Send final price')}</Button>
        <Button size='sm' variant='ghost' onClick={onBack}>{t('Back')}</Button>
      </div>
    </form>
  )
}

function Answer({ offer }) {
  const { t } = useT()
  const [declining, setDeclining] = useState(false)
  const [countering, setCountering] = useState(false)
  const accept = useForm({})
  const decline = useForm({ note: '' })
  if (countering) {
    return <Counter offer={offer} onBack={() => setCountering(false)} />
  }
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
      {offer.amount + 1 < offer.list_price && <Button size='sm' variant='outline' onClick={() => setCountering(true)}><FiTag aria-hidden /> {t('Send a final price')}</Button>}
      <Button size='sm' variant='ghost' onClick={() => setDeclining(true)}>{t('Decline')}</Button>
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
            const [label, tone] = o.status === 'pending' ? ['Needs your answer', 'warning'] : o.status === 'countered' ? ['Waiting for the customer', 'warning'] : OFFER_STATUS[o.status] ?? [o.status, 'neutral']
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
                      {o.counter_amount && <p className='mt-1 text-sm'>{t('Your final price')}: <strong>{taka(o.counter_amount)}</strong></p>}
                      {o.note && <p className='mt-1 rounded bg-paper-100 p-2 text-xs'>{o.note}</p>}
                      {o.status === 'countered' && <p className='mt-1 text-xs text-ink-muted'>{t('The customer answers by :time. You can\'t send another price for this piece.', { time: when(locale, o.expires_at) })}</p>}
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
