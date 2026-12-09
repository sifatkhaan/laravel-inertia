import { Head } from '@inertiajs/react';
import { ConversationList } from '../../components/Conversations';
import PageHeader from '../../components/ui/PageHeader';
import { useT } from '../../lib/i18n';

export default function Messages({ conversations }) {
    const { t } = useT();
    return (
        <div className='flex justify-center px-4 py-10 md:py-14'>
            <Head title={t('Messages')} />
            <div className='w-full max-w-3xl'>
                <PageHeader eyebrow={t('Account')} title={t('Messages')} className='mb-6' />
                <ConversationList conversations={conversations} base='/messages'
                    empty={t('No messages yet. You can message an artist from any of their artworks.')} />
            </div>
        </div>
    );
}
