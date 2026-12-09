import { Link, useForm } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';
import { useT } from '../../lib/i18n';

export default function Login({ status, login: knownLogin }) {
    const { t } = useT();
    const { data, setData, post, processing, errors } = useForm({ login: knownLogin ?? '', password: '', remember: false });

    const submit = (e) => {
        e.preventDefault();
        post('/login', { onFinish: () => setData('password', '') });
    };

    return (
        <AuthCard title={t('Log in')} subtitle={t('Welcome back to Borno Bilash')} status={status}>
            <form onSubmit={submit}>
                <FormField
                    id="login" label={t('Email or mobile number')} autoComplete="username" autoFocus required
                    value={data.login} onChange={(e) => setData('login', e.target.value)} error={errors.login}
                />
                <FormField
                    id="password" type="password" label={t('Password')} autoComplete="current-password" required
                    value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password}
                />
                <div className="flex items-center justify-between mb-4 text-sm">
                    <label className="flex items-center gap-2 text-ink-700">
                        <input type="checkbox" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)} />
                        {t('Remember me')}
                    </label>
                    <Link href="/forgot-password" className="text-sage-700 hover:underline">{t('Forgot password?')}</Link>
                </div>
                <SubmitButton processing={processing} busyText={t('Logging in…')}>{t('Log in')}</SubmitButton>
            </form>
            <p className="mt-5 text-center text-sm text-ink-muted">
                {t('New here?')} <Link href="/register" className="text-sage-700 font-semibold hover:underline">{t('Create an account')}</Link>
            </p>
        </AuthCard>
    );
}
