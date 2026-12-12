import { Head, Link } from '@inertiajs/react'
import { Avatar, Tag } from 'antd'
import { FiCreditCard, FiImage, FiStar, FiAlertTriangle, FiCheckCircle, FiClock, FiDollarSign, FiExternalLink, FiHeart, FiPackage, FiPlus, FiShield, FiTrendingUp } from 'react-icons/fi'
import Badge from '../../components/ui/Badge'
import { BarList, Panel, PeriodPicker, STATE, StatCard, TodoList, TrendChart } from '../../components/Dashboard'
import { PARCEL_STATUS } from '../../lib/orderStatus'
import { useT } from '../../lib/i18n'

const PAYOUT_TYPES = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', bank: 'Bank account' }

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

const ART_COLOR = { on_sale: STATE.good, in_review: STATE.warning, changes: STATE.critical, draft: STATE.neutral, archived: STATE.neutral }
const ART_STATUS = { on_sale: 'On sale', in_review: 'Waiting for review', changes: 'Needs changes', draft: 'Drafts', archived: 'Archived' }
const ARTIST_PARCEL = { pending: 'Waiting for you to confirm' }

export default function Dashboard({ artist, stats, commission, balance, fee, payout, identity_verified, agreementCurrent, lockMonths, overview }) {
  const { t, n, taka, date } = useT()

  return (
    <div>
      <Head title={t('Artist dashboard')} />

      {!agreementCurrent && (
        <div role='alert' className='mb-6 flex flex-col gap-3 rounded-md border border-warning-text/30 bg-warning-bg p-4 text-warning-text sm:flex-row sm:items-center sm:justify-between'>
          <p className='flex items-start gap-2'><FiAlertTriangle aria-hidden className='mt-1 shrink-0' /> {t('The Artist Agreement has changed. Please read it and accept the new terms.')}</p>
          <Link href='/artist/agreement' className='shrink-0 rounded bg-ink px-4 py-2 text-center text-sm font-medium text-white hover:bg-ink-800'>{t('Read the agreement')}</Link>
        </div>
      )}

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
        <div className='flex flex-wrap gap-2'>
        <Link href='/artist/artworks/create'
          className='inline-flex items-center justify-center gap-2 rounded bg-clay-600 px-4 py-2 text-sm font-medium text-white shadow-soft hover:bg-clay-700'>
          <FiPlus aria-hidden /> {t('Add artwork')}
        </Link>
        <a href={`/artists/${artist.slug}`} target='_blank' rel='noopener'
          className='inline-flex items-center justify-center gap-2 rounded border border-paper-300 px-4 py-2 text-sm font-medium text-ink hover:bg-paper-100'>
          {t('View my public page')} <FiExternalLink aria-hidden />
        </a>
        </div>
      </div>

      <div className='mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between'>
        <h2 className='text-lg font-semibold'>{t('Your shop at a glance')}</h2>
        <div className='overflow-x-auto'><PeriodPicker value={overview.period} url='/artist' /></div>
      </div>

      <div className='grid grid-cols-2 gap-3 lg:grid-cols-4'>
        <StatCard icon={<FiTrendingUp />} hue='blue' label={t('Sales')} value={taka(overview.stats.sales.value)} stat={overview.stats.sales} />
        <StatCard icon={<FiDollarSign />} hue='green' label={t('Your earnings')} value={taka(overview.stats.earnings.value)} stat={overview.stats.earnings} />
        <StatCard icon={<FiPackage />} hue='orange' label={t('Artworks sold')} value={n(overview.stats.sold.value)} stat={overview.stats.sold} />
        <StatCard icon={<FiHeart />} hue='magenta' label={t('New followers')} value={n(overview.stats.followers.value)} stat={overview.stats.followers} hint={t(':count in total', { count: n(stats.followers) })} />
      </div>

      <div className='mt-3 grid grid-cols-2 gap-3 lg:grid-cols-3'>
        <StatCard hue='green' icon={<FiCreditCard />} label={t('Available to withdraw')} value={taka(balance.available)}
          hint={<>{balance.total > balance.available && <>{t(':amount still on hold', { amount: taka(balance.total - balance.available) })} · </>}<Link href='/artist/earnings' className='underline'>{t('See earnings')}</Link></>} />
        <StatCard hue='magenta' icon={<FiImage />} label={t('Artworks on sale')} value={n(stats.published)} />
        <StatCard hue='amber' icon={<FiStar />} label={t('Rating')} value={stats.ratings > 0 ? n(stats.rating, { maximumFractionDigits: 1 }) : '—'}
          hint={stats.ratings > 0 ? t(':count reviews', { count: n(stats.ratings) }) : t('No reviews yet')} />
      </div>

      <div className='mt-5 grid gap-5 lg:grid-cols-3'>
        <Panel className='lg:col-span-2' title={t('Your earnings over time')}>
          <TrendChart hue='green' data={overview.series} monthly={overview.monthly} format={taka}
            countLabel={(c) => t(':count artworks sold', { count: n(c) })} emptyText={t('No sales in this period yet')} />
        </Panel>
        <Panel title={t('Needs your attention')}>
          <TodoList items={overview.attention} />
        </Panel>
      </div>

      <div className='mt-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3'>
        <Panel title={t('Your artworks')} action={<Link href='/artist/artworks' className='text-sm font-medium text-sage-700 hover:underline'>{t('See all')}</Link>}>
          <BarList rows={overview.artworkStatus.map((r) => ({ key: r.key, label: t(ART_STATUS[r.key]), value: r.count, display: n(r.count), color: ART_COLOR[r.key] }))} emptyText={t('No artworks yet')} />
        </Panel>
        <Panel title={t('Most viewed artworks')}>
          <BarList hue='violet' rows={overview.topArtworks.map((a) => ({ key: a.slug, label: a.title, value: a.views, display: t(':count views', { count: n(a.views) }) + (a.saved ? ' · ' + t(':count saved', { count: n(a.saved) }) : '') }))} emptyText={t('No views yet')} />
        </Panel>
        <Panel title={t('Latest orders')} action={<Link href='/artist/orders' className='text-sm font-medium text-sage-700 hover:underline'>{t('See all')}</Link>}>
          {overview.recentOrders.length === 0 ? <p className='py-6 text-center text-sm text-ink-muted'>{t('No orders yet')}</p> : (
            <ul className='divide-y divide-paper-200'>
              {overview.recentOrders.map((o) => (
                <li key={o.id}>
                  <Link href={`/artist/orders/${o.id}`} className='flex items-center justify-between gap-3 py-2.5 text-sm hover:bg-paper-50'>
                    <span className='min-w-0'>
                      <span className='block whitespace-nowrap font-mono text-xs'>{o.number}</span>
                      <span className='block text-xs text-ink-muted'>{date(o.placed_at)}</span>
                    </span>
                    <span className='flex shrink-0 flex-col items-end gap-1'>
                      <span className='font-medium'>{taka(o.earning)}</span>
                      <Badge tone={PARCEL_STATUS[o.status]?.[1] ?? 'neutral'}>{t(ARTIST_PARCEL[o.status] ?? PARCEL_STATUS[o.status]?.[0] ?? o.status)}</Badge>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Panel>
      </div>

      <div className='mt-6 grid gap-6 lg:grid-cols-2'>
        <section className='rounded-md border border-paper-300 p-4 sm:p-5'>
          <h2 className='mb-2 text-lg font-semibold'>{t('Your terms')}</h2>
          <Row label={t('Commission per sale')}>{n(commission.rate)}%</Row>
          <Row label={t('You keep')}>{n(commission.keep)}%</Row>
          {commission.tiers.map((tier) => (
            <Row key={tier.above} label={t('On the part of a price above :amount', { amount: taka(tier.above) })}>{n(tier.rate)}%</Row>
          ))}
          {commission.max_per_item !== null && (
            <Row label={t('Most commission on one artwork')}>{taka(commission.max_per_item)}</Row>
          )}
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

      <section className='mt-6 rounded-md border border-paper-300 p-4 sm:p-5'>
        <h2 className='text-lg font-semibold'>{t('What you get from a sale')}</h2>
        <p className='mt-1 text-sm text-ink-muted'>{t('Examples with your rate. Expensive work pays a lower commission.')}</p>
        <div className='mt-3 overflow-x-auto'>
          <table className='w-full text-sm'>
            <thead>
              <tr className='border-b border-paper-300 text-left text-ink-muted'>
                <th scope='col' className='py-2 pr-3 font-medium'>{t('Price')}</th>
                <th scope='col' className='py-2 pr-3 text-right font-medium'>{t('Commission')}</th>
                <th scope='col' className='py-2 text-right font-medium'>{t('You get')}</th>
              </tr>
            </thead>
            <tbody>
              {commission.examples.map((row) => (
                <tr key={row.price} className='border-b border-paper-200 last:border-0'>
                  <td className='whitespace-nowrap py-2 pr-3'>{taka(row.price)}</td>
                  <td className='py-2 pr-3 text-right text-ink-muted'>{taka(row.commission)}<span className='block text-xs'>{n(row.rate)}%</span></td>
                  <td className='py-2 text-right font-semibold'>{taka(row.earning)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <section className='mt-6 flex gap-3 rounded-md border border-sage-200 bg-sage-50 p-4 sm:p-5'>
        <FiShield aria-hidden className='mt-1 shrink-0 text-xl text-sage-700' />
        <div>
          <h2 className='text-lg font-semibold'>{t('Sell only through Borno Bilash')}</h2>
          <p className='mt-1 text-sm text-ink-muted'>
            {t('For :months months after a buyer finds you here, every sale to them goes through Borno Bilash. Do not share your phone number or payment numbers with buyers. Only sales here count for your rating and search position.', { months: n(lockMonths) })}
          </p>
        </div>
      </section>

      <p className='mt-6 text-sm text-ink-muted'>
        <Link href='/profile' className='font-medium text-sage-700 underline'>{t('Update your account details')}</Link>
      </p>
    </div>
  )
}
