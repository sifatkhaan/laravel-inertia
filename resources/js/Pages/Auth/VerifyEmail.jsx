import { Link, useForm, usePage } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import SubmitButton from '../../components/SubmitButton';
import { useT } from '../../lib/i18n';

export default function VerifyEmail({ status }) {
    const { t } = useT();
    const { auth } = usePage().props;
    const { post, processing } = useForm({});

    const submit = (e) => {
        e.preventDefault();
        post('/email/verification-notification');
    };

    return (
        <AuthCard
            title={t('Check your email')}
            subtitle={t('We sent a confirmation link to :email. Click it to verify your email address.', { email: auth?.user?.email })}
            status={status === 'verification-link-sent' ? t('A new confirmation link has been sent.') : null}
        >
            <p className="text-sm text-ink-muted mb-4">
                {t('Didn\'t get it? Check your spam folder, or send it again.')}
            </p>
            <form onSubmit={submit}>
                <SubmitButton processing={processing} busyText={t('Sending…')}>{t('Send the link again')}</SubmitButton>
            </form>
            <div className="mt-5 flex justify-between text-sm">
                <Link href="/profile" className="text-sage-700 hover:underline">{t('Wrong email? Change it')}</Link>
                <Link href="/logout" method="post" as="button" className="text-ink-muted hover:underline">{t('Log out')}</Link>
            </div>
        </AuthCard>
    );
}
