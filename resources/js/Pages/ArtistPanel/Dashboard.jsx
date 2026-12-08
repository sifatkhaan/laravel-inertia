import { Head, Link } from '@inertiajs/react'
import { Avatar, Tag } from 'antd'
import { FiCheckCircle, FiClock, FiExternalLink } from 'react-icons/fi'
import { useT } from '../../lib/i18n'

const PAYOUT_TYPES = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', bank: 'Bank account' }

function Stat({ label, value, hint }) {
  return (
    <div className='rounded-md border border-paper-300 bg-paper-50 p-4'>
      <p className='text-sm text-ink-muted'>{label}</p>
      <p className='mt-1 text-2xl font-semibold text-ink'>{value}</p>
      {hint && <p className='mt-1 text-xs text-ink-muted'>{hint}</p>}
    </div>
  )
}

function Row({ label, children }) {
  return (
    <div className='flex flex-wrap items-center justify-between gap-2 border-b border-paper-200 py-3 last:border-0'>
      <span className='text-ink-muted'>{label}</span>
      <span className='font-medium text-ink'>{children}</span>
    </div>
  )
}

function Verified({ ok }) {
  const { t } = useT()
  return ok
    ? <Tag color='green' icon={<FiCheckCircle className='mr-1 inline' />}>{t('Verified')}</Tag>
    : <Tag color='gold' icon={<FiClock className='mr-1 inline' />}>{t('Not verified yet')}</Tag>
}

const NEXT = [
  ['Add your artworks', 'Upload photos, set prices and send each artwork for review.'],
  ['Receive orders', 'Confirm new orders, pack them safely and hand them to the courier.'],
  ['Get paid', 'See what each sale earned and ask for your money to be sent.'],
]

export default function Dashboard({ artist, stats, commission, balance, fee, payout, identity_verified }) {
  const { t, n, taka, date } = useT()

  return (
    <div>
      <Head title={t('Artist dashboard')} />

      <div className='mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between'>
        <div className='flex min-w-0 items-center gap-4'>
          <Avatar src={artist.photo} size={64} className='shrink-0'>{artist.name?.[0]}</Avatar>
          <div className='min-w-0'>
            <h1 className='truncate text-2xl font-semibold sm:text-3xl'>{t('Welcome, :name', { name: artist.name })}</h1>
            <p className='text-sm text-ink-muted'>
              {[artist.place, artist.approved_at && t('Artist since :date', { date: date(artist.approved_at) })].filter(Boolean).join(' · ')}
            </p>
          </div>
        </div>
        <a href={`/artists/${artist.slug}`} target='_blank' rel='noopener'
          className='inline-flex items-center justify-center gap-2 rounded border border-paper-300 px-4 py-2 text-sm font-medium text-ink hover:bg-paper-100'>
          {t('View my public page')} <FiExternalLink aria-hidden />
        </a>
      </div>

      <div className='grid grid-cols-2 gap-3 lg:grid-cols-4'>
        <Stat label={t('Artworks on sale')} value={n(stats.published)} />
        <Stat label={t('Followers')} value={n(stats.followers)} />
        <Stat label={t('Available to withdraw')} value={taka(balance.available)}
          hint={balance.total > balance.available ? t(':amount still on hold', { amount: taka(balance.total - balance.available) }) : null} />
        <Stat label={t('Rating')} value={stats.ratings > 0 ? n(stats.rating, { maximumFractionDigits: 1 }) : '—'}
          hint={stats.ratings > 0 ? t(':count reviews', { count: n(stats.ratings) }) : t('No reviews yet')} />
      </div>

      <div className='mt-6 grid gap-6 lg:grid-cols-2'>
        <section className='rounded-md border border-paper-300 p-4 sm:p-5'>
          <h2 className='mb-2 text-lg font-semibold'>{t('Your terms')}</h2>
          <Row label={t('Commission per sale')}>{n(commission.rate)}%</Row>
          <Row label={t('You keep')}>{n(commission.keep)}%</Row>
          <Row label={t('Registration fee')}>
            {!fee ? '—'
              : fee.status === 'paid' ? t('Paid')
                : fee.amount_due > 0 ? t(':amount due', { amount: taka(fee.amount_due) })
                  : t('Waived')}
          </Row>
          {fee?.amount_due > 0 && fee.status !== 'paid' && (
            <p className='mt-2 text-sm text-ink-muted'>{t('Nothing to pay now. We will tell you before it is collected.')}</p>
          )}
        </section>

        <section className='rounded-md border border-paper-300 p-4 sm:p-5'>
          <h2 className='mb-2 text-lg font-semibold'>{t('Where we send your money')}</h2>
          {payout ? (
            <>
              <Row label={t(PAYOUT_TYPES[payout.type] ?? payout.type)}>
                <span className='font-mono'>{payout.masked_number}</span>
              </Row>
              {payout.bank_name && <Row label={t('Bank')}>{payout.bank_name}</Row>}
              <Row label={t('Payout details')}><Verified ok={payout.verified} /></Row>
            </>
          ) : <p className='text-ink-muted'>—</p>}
          <Row label={t('NID')}><Verified ok={identity_verified} /></Row>
          <p className='mt-2 text-sm text-ink-muted'>{t('To change these, please contact us. We check every change before money is sent.')}</p>
        </section>
      </div>

      <section className='mt-6 rounded-md border border-dashed border-paper-400 p-4 sm:p-5'>
        <h2 className='text-lg font-semibold'>{t('Coming soon to your dashboard')}</h2>
        <ol className='mt-3 grid gap-4 sm:grid-cols-3'>
          {NEXT.map(([title, text], i) => (
            <li key={title} className='flex gap-3'>
              <span className='flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-sage-50 text-sm font-semibold text-sage-800'>{n(i + 1)}</span>
              <span>
                <span className='block font-medium'>{t(title)}</span>
                <span className='block text-sm text-ink-muted'>{t(text)}</span>
              </span>
            </li>
          ))}
        </ol>
        <p className='mt-4 text-sm text-ink-muted'>
          <Link href='/profile' className='font-medium text-sage-700 underline'>{t('Update your account details')}</Link>
        </p>
      </section>
    </div>
  )
}
