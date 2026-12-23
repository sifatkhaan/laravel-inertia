import { Head, Link, router, useForm } from '@inertiajs/react';
import FormField, { inputClass } from '../../components/FormField';
import InputLabel from '../../components/InputLabel';
import SubmitButton from '../../components/SubmitButton';
import Alert from '../../components/ui/Alert';
import Card from '../../components/ui/Card';
import PageHeader from '../../components/ui/PageHeader';
import { useT } from '../../lib/i18n';

const STATUS_TEXT = {
    'profile-updated': 'Your profile has been saved.',
    'profile-updated-verify-email': 'Saved. We sent a confirmation link to your new email address.',
    'password-updated': 'Your password has been changed.',
    'deletion-requested': 'We got your request to delete the account.',
    'deletion-withdrawn': 'Your account stays. The request is taken back.',
};

function DeleteAccount({ askedAt }) {
    const { t, date } = useT();
    const form = useForm({ current_password: '' });
    const ask = (e) => {
        e.preventDefault();
        form.post('/profile/deletion', { preserveScroll: true, errorBag: 'deletion', onFinish: () => form.reset() });
    };
    if (askedAt) {
        return (
            <div className="text-sm">
                <p className="mb-3">{t('You asked on :date. We delete the account once nothing is open on it, and email you.', { date: date(askedAt) })}</p>
                <button type="button" className="underline" onClick={() => router.delete('/profile/deletion', { preserveScroll: true })}>{t('Keep my account')}</button>
            </div>
        );
    }
    return (
        <form onSubmit={ask}>
            <FormField id="deletion_password" type="password" label={t('Current password')} autoComplete="current-password" required
                value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} error={form.errors.current_password} />
            <SubmitButton processing={form.processing} busyText={t('Saving…')} block={false}>{t('Ask to delete my account')}</SubmitButton>
        </form>
    );
}

function Section({ title, subtitle, children }) {
    return (
        <Card as="section" className="mb-6">
            <h2 className="text-2xl font-semibold">{title}</h2>
            <p className="mt-1 mb-5 text-sm text-ink-muted">{subtitle}</p>
            {children}
        </Card>
    );
}

export default function Edit({ profile, status, canAskDeletion, deletionAskedAt }) {
    const { t } = useT();
    const details = useForm({
        name: profile.name ?? '',
        email: profile.email ?? '',
        phone: profile.phone ?? '',
        locale: profile.locale ?? 'bn',
    });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });

    const saveDetails = (e) => {
        e.preventDefault();
        details.patch('/profile', { preserveScroll: true });
    };

    const savePassword = (e) => {
        e.preventDefault();
        password.put('/profile/password', {
            preserveScroll: true,
            errorBag: 'password',
            onSuccess: () => password.reset(),
            onError: () => password.reset('current_password', 'password', 'password_confirmation'),
        });
    };

    return (
        <div className="flex justify-center px-4 py-10 md:py-14">
            <Head title={t('My profile')} />
            <div className="w-full max-w-2xl">
                <PageHeader eyebrow={t('Account')} title={t('My profile')} className="mb-6" />
                <Alert tone="success" className="mb-6">{STATUS_TEXT[status] && t(STATUS_TEXT[status])}</Alert>

                <Section title={t('Personal details')} subtitle={t('How we reach you about orders.')}>
                    {!profile.email_verified && (
                        <Alert tone="warning" className="mb-4">
                            {t('Your email is not verified yet.')} <Link href="/verify-email" className="underline">{t('Verify it now')}</Link>
                        </Alert>
                    )}
                    <form onSubmit={saveDetails}>
                        <FormField id="name" label={t('Full name')} autoComplete="name" required
                            value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} error={details.errors.name} />
                        <FormField id="email" type="email" label={t('Email')} autoComplete="email" required
                            hint={t('If you change it, we will ask you to confirm the new address.')}
                            value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} error={details.errors.email} />
                        <FormField id="phone" type="tel" label={t('Mobile number')} autoComplete="tel" placeholder="01XXXXXXXXX"
                            value={details.data.phone} onChange={(e) => details.setData('phone', e.target.value)} error={details.errors.phone} />
                        <div className="mb-4">
                            <InputLabel htmlFor="locale" value={t('Language')} />
                            <select id="locale" className={inputClass}
                                value={details.data.locale} onChange={(e) => details.setData('locale', e.target.value)}>
                                <option value="bn">বাংলা</option>
                                <option value="en">English</option>
                            </select>
                        </div>
                        <SubmitButton processing={details.processing} busyText={t('Saving…')} block={false}>{t('Save')}</SubmitButton>
                    </form>
                </Section>

                <Section title={t('Change password')} subtitle={t('Use at least 8 characters.')}>
                    <form onSubmit={savePassword}>
                        <FormField id="current_password" type="password" label={t('Current password')} autoComplete="current-password" required
                            value={password.data.current_password} onChange={(e) => password.setData('current_password', e.target.value)}
                            error={password.errors.current_password} />
                        <FormField id="new_password" type="password" label={t('New password')} autoComplete="new-password" required
                            value={password.data.password} onChange={(e) => password.setData('password', e.target.value)}
                            error={password.errors.password} />
                        <FormField id="password_confirmation" type="password" label={t('Confirm new password')} autoComplete="new-password" required
                            value={password.data.password_confirmation} onChange={(e) => password.setData('password_confirmation', e.target.value)}
                            error={password.errors.password_confirmation} />
                        <SubmitButton processing={password.processing} busyText={t('Saving…')} block={false}>{t('Change password')}</SubmitButton>
                    </form>
                </Section>

                {canAskDeletion && (
                    <Section title={t('Delete account')} subtitle={t('We remove your profile, addresses, saved artworks and messages to our team. Order and payment records stay as long as the law asks.')}>
                        <DeleteAccount askedAt={deletionAskedAt} />
                    </Section>
                )}
            </div>
        </div>
    );
}
