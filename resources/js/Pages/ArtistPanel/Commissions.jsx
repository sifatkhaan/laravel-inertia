import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import { TextAreaField } from '../../components/ArtistApplication'
import FormField, { inputClass } from '../../components/FormField'
import InputError from '../../components/InputError'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import { COMMISSION_STATUS } from '../../lib/commissions'
import { useT } from '../../lib/i18n'

function Settings({ settings, limits }) {
  const { t } = useT()
  const { data, setData, put, processing, errors, isDirty } = useForm({ accepts: settings.accepts, min_price: settings.min_price ?? '', note: settings.note })
  const save = (e) => { e.preventDefault(); put('/artist/commissions/settings', { preserveScroll: true }) }
  return (
    <Card className='mb-6 p-4'>
      <form onSubmit={save} noValidate>
        <label className='flex items-start gap-2'>
          <input type='checkbox' className='mt-1' checked={data.accepts} onChange={(e) => setData('accepts', e.target.checked)} />
          <span><span className='font-semibold'>{t('I take custom artwork requests')}</span>
            <span className='block text-sm text-ink-muted'>{t('Customers see a button on your page to ask you for a piece made for them.')}</span></span>
        </label>
        {data.accepts && (
          <div className='mt-4 grid gap-x-4 sm:grid-cols-2'>
            <FormField id='min_price' label={t('Lowest price you take (৳, optional)')} type='number' min={limits.min} value={data.min_price} onChange={(e) => setData('min_price', e.target.value)} error={errors.min_price} />
            <TextAreaField id='note' label={t('A note for customers (optional)')} hint={t('What you make, how long it usually takes. No phone numbers or links.')} rows={3} maxLength={300}
              value={data.note} onChange={(e) => setData('note', e.target.value)} error={errors.note} className='sm:col-span-2' />
          </div>
        )}
        <Button type='submit' size='sm' className='mt-2' loading={processing} disabled={!isDirty}>{t('Save')}</Button>
      </form>
    </Card>
  )
}

function Answer({ r, limits }) {
  const { t } = useT()
  const [mode, setMode] = useState(null)
  const { data, setData, post, processing, errors, reset } = useForm({ price: r.budget || '', days: '', note: '' })
  const send = (e) => { e.preventDefault(); post(`/artist/commissions/${r.id}/${mode}`, { preserveScroll: true, onSuccess: () => { reset(); setMode(null) } }) }
  if (!mode) {
    return (
      <div className='mt-3 flex flex-wrap gap-2'>
        <Button size='sm' onClick={() => setMode('quote')}>{t('Send a price')}</Button>
        <Button size='sm' variant='ghost' onClick={() => setMode('decline')}>{t('Say no')}</Button>
      </div>
    )
  }
  return (
    <form onSubmit={send} className='mt-3 rounded-md border border-paper-200 p-3' noValidate>
      {mode === 'quote' && (
        <div className='grid gap-x-4 sm:grid-cols-2'>
          <FormField id={`price-${r.id}`} label={t('Your price (৳)')} type='number' min={limits.min} max={limits.max} value={data.price} onChange={(e) => setData('price', e.target.value)} error={errors.price} />
          <FormField id={`days-${r.id}`} label={t('Days to finish')} type='number' min='1' max={limits.days} value={data.days} onChange={(e) => setData('days', e.target.value)} error={errors.days} />
        </div>
      )}
      <TextAreaField id={`note-${r.id}`} label={mode === 'quote' ? t('A note (optional)') : t('Why (optional)')} rows={2} maxLength={500} value={data.note} onChange={(e) => setData('note', e.target.value)} error={errors.note} />
      {mode === 'quote' && <p className='mb-3 text-xs text-ink-muted'>{t('The customer has :days days to accept. Our usual commission is taken when it sells.', { days: limits.quoteDays })}</p>}
      <div className='flex gap-2'>
        <Button type='submit' size='sm' loading={processing} variant={mode === 'decline' ? 'outline' : 'primary'}>{mode === 'quote' ? t('Send price') : t('Decline request')}</Button>
        <Button size='sm' variant='ghost' onClick={() => setMode(null)}>{t('Back')}</Button>
      </div>
    </form>
  )
}

function Attach({ r, drafts }) {
  const { t } = useT()
  const { data, setData, post, processing, errors } = useForm({ artwork_id: '' })
  const withdraw = useForm({ note: '' })
  if (r.artwork) {
    return (
      <p className='mt-3 text-sm'>
        {t('Linked artwork:')} <Link href={`/artist/artworks/${r.artwork.id}/edit`} className='font-medium underline'>{r.artwork.title}</Link>
        {r.status === 'making' && <span className='block text-xs text-ink-muted'>{t('Send it for review from its page. The customer is told once it is approved.')}</span>}
      </p>
    )
  }
  return (
    <div className='mt-3 rounded-md bg-paper-100 p-3 text-sm'>
      <p className='mb-2'>{t('When it is finished, add it as a new artwork (photos and details), then link it here. It will be kept for this customer at the agreed price.')}</p>
      {drafts.length === 0
        ? <Button size='sm' href='/artist/artworks/create' variant='outline'>{t('Add the finished artwork')}</Button>
        : (
          <form className='flex flex-wrap items-end gap-2' onSubmit={(e) => { e.preventDefault(); post(`/artist/commissions/${r.id}/attach`, { preserveScroll: true }) }}>
            <select className={inputClass} value={data.artwork_id} onChange={(e) => setData('artwork_id', e.target.value)} aria-label={t('Finished artwork')}>
              <option value=''>{t('Choose the artwork')}</option>
              {drafts.map((d) => <option key={d.id} value={d.id}>{d.title}</option>)}
            </select>
            <Button type='submit' size='sm' loading={processing} disabled={!data.artwork_id}>{t('Link it')}</Button>
          </form>
        )}
      <InputError message={errors.artwork_id} className='mt-2' />
      <button type='button' className='mt-3 text-xs text-danger-text underline'
        onClick={() => window.confirm(t('Stop this request? The customer will be told.')) && withdraw.post(`/artist/commissions/${r.id}/withdraw`, { preserveScroll: true })}>
        {t('I can\'t finish it')}
      </button>
    </div>
  )
}

/** Custom artwork requests for the artist (step 5.5). */
export default function ArtistCommissions({ settings, limits, drafts = [], requests = [] }) {
  const { t, taka, n, date } = useT()
  const { errors } = usePage().props
  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={t('Custom requests')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Custom requests')}</h1>
      <p className='mb-5 text-sm text-ink-muted'>{t('Customers ask you to make a piece for them. Send a price or say no. Once they accept, make it, add it as a new artwork and link it; after our review only that customer can buy it, through the normal checkout.')}</p>
      <Settings settings={settings} limits={limits} />
      {errors.request && <Alert tone='danger' className='mb-4'>{errors.request}</Alert>}
      {requests.length === 0 ? <p className='text-sm text-ink-muted'>{t('No requests yet.')}</p> : (
        <ul className='space-y-4'>
          {requests.map((r) => {
            const [label, tone] = COMMISSION_STATUS[r.status] ?? [r.status, 'neutral']
            return (
              <li key={r.id} className='rounded-lg border border-paper-200 bg-white p-4'>
                <div className='flex flex-wrap items-center justify-between gap-2'>
                  <span className='font-semibold'>{r.customer}</span>
                  <Badge tone={r.ordered ? 'success' : tone}>{r.ordered ? t('Ordered') : t(label)}</Badge>
                </div>
                <p className='mt-2 whitespace-pre-line text-sm'>{r.brief}</p>
                <p className='mt-2 text-xs text-ink-muted'>
                  {[r.size, r.medium, t('Budget :amount', { amount: taka(r.budget) }), r.wanted_by && t('Wanted by :date', { date: date(r.wanted_by) }), date(r.at)].filter(Boolean).join(' · ')}
                </p>
                {r.quote_price && <p className='mt-2 text-sm'>{t('Your price:')} <strong>{taka(r.quote_price)}</strong> · {t('about :days days', { days: n(r.quote_days) })}</p>}
                {r.status === 'requested' && <Answer r={r} limits={limits} />}
                {r.status === 'deposit' && <p className='mt-2 rounded-md bg-amber-50 p-2 text-xs'>{t('The customer accepted your price. Wait until we tell you their advance is checked, then start.')}</p>}
                {['making', 'ready'].includes(r.status) && !r.ordered && <Attach r={r} drafts={drafts} />}
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
