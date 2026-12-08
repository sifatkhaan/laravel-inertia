import { useForm, usePage } from '@inertiajs/react';
import { ApplicationShell } from '../../../components/ArtistApplication';
import FormField from '../../../components/FormField';
import InputError from '../../../components/InputError';
import Button from '../../../components/ui/Button';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

export default function Agreement({ steps, agreement }) {
    const { t } = useT();
    const { auth } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({ accepted: false, signed_name: '' });

    const submit = (e) => {
        e.preventDefault();
        post('/artist/apply/agreement', { preserveScroll: 'errors' });
    };

    return (
        <ApplicationShell steps={steps} current="agreement" title={agreement.title}
            subtitle={t('Read it carefully. When you accept it, your application is sent for review.')}>
            <Card className="mb-6">
                {/* Server-made HTML from our own Markdown, with raw HTML stripped. */}
                <div className="legal max-h-[60vh] overflow-y-auto pr-2" tabIndex={0} aria-label={agreement.title}
                    dangerouslySetInnerHTML={{ __html: agreement.html }} />
            </Card>

            <form onSubmit={submit} noValidate>
                <Card className="mb-6">
                    <label className="flex items-start gap-3">
                        <input type="checkbox" className="mt-1 h-5 w-5 shrink-0 rounded border-paper-400 text-sage-700 focus:ring-sage-200"
                            checked={data.accepted} onChange={(e) => setData('accepted', e.target.checked)}
                            aria-invalid={errors.accepted ? true : undefined} />
                        <span>{t('I have read the Artist Agreement and accept it. The work I list is my own original work.')}</span>
                    </label>
                    <InputError message={errors.accepted} className="mt-2" />
                    <FormField id="signed_name" className="mt-5" label={t('Type your full name as your signature')} required autoComplete="name"
                        placeholder={auth?.user?.name} value={data.signed_name} onChange={(e) => setData('signed_name', e.target.value)}
                        error={errors.signed_name} />
                </Card>
                <div className="flex flex-wrap justify-between gap-3">
                    <Button href="/artist/apply/identity" variant="ghost">{t('Back')}</Button>
                    <Button type="submit" loading={processing}>{t('Accept and send application')}</Button>
                </div>
            </form>
        </ApplicationShell>
    );
}
