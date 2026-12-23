import { Head, Link, router } from '@inertiajs/react'
import { FiBell, FiChevronRight } from 'react-icons/fi'
import Button from '../../components/ui/Button'
import Container from '../../components/ui/Container'
import Pagination from '../../components/ui/Pagination'
import { useT } from '../../lib/i18n'

/** Everything we emailed this member, inside the site too: the subject and a link. */
export default function Notifications({ notices }) {
  const { t, locale } = useT()
  const items = notices.data ?? []
  const when = (v) => new Date(v).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })

  return (
    <Container className='max-w-3xl py-10 md:py-14'>
      <Head title={t('Notifications')} />
      <div className='mb-6 flex flex-wrap items-center justify-between gap-3'>
        <h1 className='text-3xl font-semibold md:text-4xl'>{t('Notifications')}</h1>
        {items.some((i) => !i.read) && (
          <Button size='sm' variant='outline' onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}>{t('Mark all as read')}</Button>
        )}
      </div>
      {items.length === 0 ? (
        <div className='flex flex-col items-center py-12 text-center'>
          <FiBell aria-hidden className='text-5xl text-paper-400' />
          <p className='mt-4 text-lg'>{t('No notifications yet.')}</p>
          <p className='mt-1 text-sm text-ink-muted'>{t('News about your orders, messages and offers will show here.')}</p>
        </div>
      ) : (
        <ul className='divide-y divide-paper-200 overflow-hidden rounded-md border border-paper-300 bg-white'>
          {items.map((i) => (
            <li key={i.id}>
              <Link href={`/notifications/${i.id}/open`} method='post' as='button' type='button' preserveScroll={!i.link}
                className={`flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-paper-100 ${i.read ? '' : 'bg-sage-50'}`}>
                <span aria-hidden className={`h-2 w-2 shrink-0 rounded-full ${i.read ? 'bg-transparent' : 'bg-clay-600'}`} />
                <span className='min-w-0 flex-1'>
                  <span className={`block break-words ${i.read ? 'text-ink-muted' : 'font-semibold'}`}>{i.title}{!i.read && <span className='sr-only'> ({t('New')})</span>}</span>
                  <span className='block text-xs text-ink-muted'>{when(i.at)}</span>
                </span>
                {i.link && <FiChevronRight aria-hidden className='shrink-0 text-ink-muted' />}
              </Link>
            </li>
          ))}
        </ul>
      )}
      <Pagination links={notices.links} className='mt-6' />
      <p className='mt-6 text-xs text-ink-muted'>{t('Notifications are kept for 90 days.')}</p>
    </Container>
  )
}
