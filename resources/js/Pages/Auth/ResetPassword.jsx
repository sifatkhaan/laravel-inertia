import { useForm } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';
import { useT } from '../../lib/i18n';

export default function ResetPassword({ token, email }) {
    const { t } = useT();
    const { data, setData, post, processing, errors, reset } = useForm({
        token, email, password: '', password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/reset-password', { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthCard title={t('Choose a new password')}>
            <form onSubmit={submit}>
                <FormField id="email" type="email" label={t('Email')} autoComplete="username" required
                    value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} />
                <FormField id="password" type="password" label={t('New password')} autoComplete="new-password" autoFocus required
                    hint={t('At least 8 characters.')}
                    value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password} />
                <FormField id="password_confirmation" type="password" label={t('Confirm new password')} autoComplete="new-password" required
                    value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)}
                    error={errors.password_confirmation} />
                <SubmitButton processing={processing} busyText={t('Saving…')}>{t('Reset password')}</SubmitButton>
            </form>
        </AuthCard>
    );
}
