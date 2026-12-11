import { Head, Link, useForm } from '@inertiajs/react'
import { TextAreaField } from '../../components/ArtistApplication'
import FormField from '../../components/FormField'
import Button from '../../components/ui/Button'
import Container from '../../components/ui/Container'
import { useT } from '../../lib/i18n'

/** Asking an artist to make an artwork (step 5.5). */
export default function CommissionCreate({ artist, minBudget, maxBudget }) {
  const { t, taka } = useT()
  const { data, setData, post, processing, errors } = useForm({ brief: '', size: '', medium: '', budget: '', wanted_by: '' })
  const submit = (e) => { e.preventDefault(); post(`/artists/${artist.slug}/custom`) }

  return (
    <Container className='max-w-2xl py-8'>
      <Head title={t('Ask for a custom artwork')} />
      <Link href={artist.url} className='text-sm text-ink-muted hover:underline'>← {artist.name}</Link>
      <h1 className='mt-2 text-2xl font-semibold'>{t('Ask :artist for a custom artwork', { artist: artist.name })}</h1>
      <p className='mt-2 text-sm text-ink-muted'>{t('Describe what you would like. The artist replies with a price and how long it takes. You pay only when the finished piece is ready and you choose to buy it, through the usual checkout.')}</p>
      {artist.note && <p className='mt-3 rounded-md bg-paper-100 p-3 text-sm'>{artist.note}</p>}
      {artist.min_price && <p className='mt-2 text-sm'>{t('Custom work from :price.', { price: taka(artist.min_price) })}</p>}

      <form onSubmit={submit} className='mt-6' noValidate>
        <TextAreaField id='brief' label={t('What would you like?')} hint={t('Subject, colours, mood, where it will hang. At least 30 characters. Please don\'t share phone numbers or links; talk through the site.')}
          value={data.brief} onChange={(e) => setData('brief', e.target.value)} error={errors.brief} rows={6} maxLength={2000} />
        <div className='grid gap-x-4 sm:grid-cols-2'>
          <FormField id='size' label={t('Size (optional)')} hint={t('For example: 24 × 36 inches')} value={data.size} onChange={(e) => setData('size', e.target.value)} error={errors.size} maxLength={100} />
          <FormField id='medium' label={t('Medium (optional)')} hint={t('For example: oil on canvas')} value={data.medium} onChange={(e) => setData('medium', e.target.value)} error={errors.medium} maxLength={100} />
          <FormField id='budget' label={t('Your budget (৳)')} type='number' min={minBudget} max={maxBudget} value={data.budget} onChange={(e) => setData('budget', e.target.value)} error={errors.budget} />
          <FormField id='wanted_by' label={t('Wanted by (optional)')} type='date' value={data.wanted_by} onChange={(e) => setData('wanted_by', e.target.value)} error={errors.wanted_by} />
        </div>
        <Button type='submit' loading={processing}>{t('Send request')}</Button>
      </form>
    </Container>
  )
}
