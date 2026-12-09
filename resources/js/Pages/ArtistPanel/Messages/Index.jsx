import { Head } from '@inertiajs/react'
import { ConversationList } from '../../../components/Conversations'
import { useT } from '../../../lib/i18n'

export default function ArtistMessages({ conversations }) {
  const { t } = useT()
  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={t('Messages')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Messages')}</h1>
      <p className='mb-5 text-sm text-ink-muted'>{t('Customers write to you from your artworks. Answer here; phone numbers, emails and links are hidden on both sides.')}</p>
      <ConversationList conversations={conversations} base='/artist/messages' empty={t('No messages yet.')} />
    </div>
  )
}
