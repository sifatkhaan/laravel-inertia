import { Head, Link } from '@inertiajs/react'
import { FiArrowLeft } from 'react-icons/fi'
import { Thread } from '../../../components/Conversations'
import { useT } from '../../../lib/i18n'

export default function ArtistThread(props) {
  const { t } = useT()
  const c = props.conversation
  return (
    <div className='mx-auto max-w-2xl'>
      <Head title={c.name} />
      <Link href='/artist/messages' className='inline-flex items-center gap-1 text-sm text-ink-muted hover:text-ink'><FiArrowLeft aria-hidden /> {t('Messages')}</Link>
      <h1 className='mb-4 mt-2 text-2xl font-semibold'>{c.name}</h1>
      <Thread {...props} postTo={`/artist/messages/${c.id}`} />
    </div>
  )
}
