import { Head, Link, router, usePage } from '@inertiajs/react'
import { FiEdit3 } from 'react-icons/fi'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Container from '../../components/ui/Container'
import { COMMISSION_STATUS } from '../../lib/commissions'
import { useT } from '../../lib/i18n'

/** The customer's custom artwork requests (step 5.5). */
export default function CommissionIndex({ requests = [] }) {
  const { t, taka, n, date } = useT()
  const { errors } = usePage().props
  const act = (r, what, question) => { if (!question || window.confirm(question)) router.post(`/custom-requests/${r.id}/${what}`, {}, { preserveScroll: true }) }

  return (
    <Container className='max-w-3xl py-8'>
      <Head title={t('Custom artwork requests')} />
      <h1 className='text-2xl font-semibold'>{t('Custom artwork requests')}</h1>
      <p className='mt-1 text-sm text-ink-muted'>{t('Ask an artist from their page. You pay only when the finished piece is ready and you buy it.')}</p>
      {errors.request && <Alert tone='danger' className='mt-4'>{errors.request}</Alert>}
      {requests.length === 0 ? (
        <div className='mt-10 text-center text-ink-muted'><FiEdit3 aria-hidden className='mx-auto mb-2 text-3xl' />{t('You have not asked for a custom artwork yet.')}</div>
      ) : (
        <ul className='mt-6 space-y-4'>
          {requests.map((r) => {
            const [label, tone] = COMMISSION_STATUS[r.status] ?? [r.status, 'neutral']
            return (
              <li key={r.id} className='rounded-lg border border-paper-200 p-4'>
                <div className='flex flex-wrap items-center justify-between gap-2'>
                  <Link href={r.artist_url ?? '#'} className='font-semibold hover:underline'>{r.artist}</Link>
                  <Badge tone={r.ordered ? 'success' : tone}>{r.ordered ? t('Ordered') : t(label)}</Badge>
                </div>
                <p className='mt-2 whitespace-pre-line text-sm'>{r.brief}</p>
                <p className='mt-2 text-xs text-ink-muted'>
                  {[r.size, r.medium, t('Budget :amount', { amount: taka(r.budget) }), r.wanted_by && t('Wanted by :date', { date: date(r.wanted_by) }), date(r.at)].filter(Boolean).join(' · ')}
                </p>
                {r.quote_price && (
                  <div className='mt-3 rounded-md bg-paper-100 p-3 text-sm'>
                    <p><strong>{taka(r.quote_price)}</strong> · {t('about :days days', { days: n(r.quote_days) })}</p>
                    {r.status === 'quoted' && r.quote_expires_at && <p className='text-xs text-ink-muted'>{t('Accept by :date', { date: date(r.quote_expires_at) })}</p>}
                  </div>
                )}
                {r.artist_note && <p className='mt-2 text-sm text-ink-muted'>“{r.artist_note}”</p>}
                <div className='mt-3 flex flex-wrap gap-2'>
                  {r.status === 'quoted' && <Button size='sm' onClick={() => act(r, 'accept', t('Accept :price? The artist will start making it.', { price: taka(r.quote_price) }))}>{t('Accept the price')}</Button>}
                  {r.artwork_url && !r.ordered && <Button size='sm' href={r.artwork_url}>{t('See and buy it')}</Button>}
                  {['requested', 'quoted', 'making', 'ready'].includes(r.status) && !r.ordered && (
                    <Button size='sm' variant='ghost' onClick={() => act(r, 'cancel', t('Cancel this request?'))}>{t('Cancel request')}</Button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </Container>
  )
}
