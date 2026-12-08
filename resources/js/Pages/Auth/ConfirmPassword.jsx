import { useForm } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';
import { useT } from '../../lib/i18n';

export default function ConfirmPassword() {
    const { t } = useT();
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    const submit = (e) => {
        e.preventDefault();
        post('/confirm-password', { onFinish: () => reset('password') });
    };

    return (
        <AuthCard title={t('Confirm your password')}
            subtitle={t('This page holds sensitive details. Please enter your password again to continue.')}>
            <form onSubmit={submit}>
                <FormField id="password" type="password" label={t('Password')} autoComplete="current-password" autoFocus required
                    value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password} />
                <SubmitButton processing={processing}>{t('Confirm')}</SubmitButton>
            </form>
        </AuthCard>
    );
}
