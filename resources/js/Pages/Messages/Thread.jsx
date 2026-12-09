import { Head, Link } from '@inertiajs/react';
import { FiArrowLeft } from 'react-icons/fi';
import { Thread } from '../../components/Conversations';
import { useT } from '../../lib/i18n';

export default function MessageThread(props) {
    const { t } = useT();
    const c = props.conversation;
    return (
        <div className='flex justify-center px-4 py-8 md:py-12'>
            <Head title={c.name} />
            <div className='w-full max-w-2xl'>
                <Link href='/messages' className='inline-flex items-center gap-1 text-sm text-ink-muted hover:text-ink'><FiArrowLeft aria-hidden /> {t('Messages')}</Link>
                <h1 className='mb-4 mt-2 text-2xl font-semibold'>
                    {c.artist_url ? <Link href={c.artist_url} className='hover:underline'>{c.name}</Link> : c.name}
                </h1>
                <Thread {...props} postTo={`/messages/${c.id}`} />
            </div>
        </div>
    );
}
