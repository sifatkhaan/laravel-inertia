import { Link, useForm } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';
import { useT } from '../../lib/i18n';

export default function Register() {
    const { t } = useT();
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '', email: '', phone: '', password: '', password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/register', { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthCard title={t('Create an account')} subtitle={t('Buy original art from Bangladeshi artists')}>
            <form onSubmit={submit}>
                <FormField id="name" label={t('Full name')} autoComplete="name" autoFocus required
                    value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} />
                <FormField id="email" type="email" label={t('Email')} autoComplete="email" required
                    value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} />
                <FormField id="phone" type="tel" label={t('Mobile number (optional)')} autoComplete="tel" placeholder="01XXXXXXXXX"
                    hint={t('Used for delivery updates. You can also log in with it.')}
                    value={data.phone} onChange={(e) => setData('phone', e.target.value)} error={errors.phone} />
                <FormField id="password" type="password" label={t('Password')} autoComplete="new-password" required
                    hint={t('At least 8 characters.')}
                    value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password} />
                <FormField id="password_confirmation" type="password" label={t('Confirm password')} autoComplete="new-password" required
                    value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)}
                    error={errors.password_confirmation} />
                <SubmitButton processing={processing} busyText={t('Creating account…')}>{t('Create account')}</SubmitButton>
            </form>
            <p className="mt-5 text-center text-sm text-ink-muted">
                {t('Already have an account?')} <Link href="/login" className="text-sage-700 font-semibold hover:underline">{t('Log in')}</Link>
            </p>
        </AuthCard>
    );
}
