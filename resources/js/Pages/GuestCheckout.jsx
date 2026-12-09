import { Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { FiLock, FiMail } from 'react-icons/fi';
import AuthCard from '../components/AuthCard';
import FormField from '../components/FormField';
import SubmitButton from '../components/SubmitButton';
import Button from '../components/ui/Button';
import { useT } from '../lib/i18n';

/** Ordering without an account: name and email, then the 6-digit code from the email. */
export default function GuestCheckout({ pending, minutes }) {
    const { t, n } = useT();
    const details = useForm({ name: pending?.name ?? '', email: pending?.email ?? '' });
    const code = useForm({ code: '' });
    const [wait, setWait] = useState(pending?.resend_in ?? 0);

    useEffect(() => setWait(pending?.resend_in ?? 0), [pending?.resend_in, pending?.email]);
    useEffect(() => {
        if (wait <= 0) return undefined;
        const id = setTimeout(() => setWait((s) => s - 1), 1000);
        return () => clearTimeout(id);
    }, [wait]);

    const send = (e) => {
        e?.preventDefault();
        details.post('/checkout/guest/code', { preserveScroll: true, onSuccess: () => code.reset() });
    };

    return (
        <AuthCard title={t('Checkout')} subtitle={t('Order without making an account first. We only need to check your email.')}>
            {!pending ? (
                <>
                    <form onSubmit={send}>
                        <FormField id="name" label={t('Your name')} autoComplete="name" required maxLength={100} autoFocus
                            value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} error={details.errors.name} />
                        <FormField id="email" type="email" label={t('Email')} autoComplete="email" required maxLength={255}
                            hint={t('We email you a code now, and later where your order is.')}
                            value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} error={details.errors.email} />
                        <SubmitButton processing={details.processing} busyText={t('Sending…')}><FiMail aria-hidden /> {t('Send me a code')}</SubmitButton>
                    </form>
                    <div className="my-6 flex items-center gap-3 text-xs uppercase tracking-wider text-ink-soft">
                        <span className="h-px flex-1 bg-paper-300" />{t('or')}<span className="h-px flex-1 bg-paper-300" />
                    </div>
                    <Button variant="outline" block href="/login">{t('Log in to your account')}</Button>
                </>
            ) : (
                <>
                    <form onSubmit={(e) => { e.preventDefault(); code.post('/checkout/guest/verify'); }}>
                        <p className="mb-4 text-sm">
                            {t('Type the 6-digit code we sent to :email. It works for :minutes minutes.', { email: pending.email, minutes: n(minutes) })}
                        </p>
                        <FormField id="code" label={t('Code')} inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required autoFocus
                            className="[&_input]:text-center [&_input]:font-mono [&_input]:text-2xl [&_input]:tracking-[0.5em]"
                            value={code.data.code} onChange={(e) => code.setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                            error={code.errors.code} />
                        <SubmitButton processing={code.processing} busyText={t('Checking…')}><FiLock aria-hidden /> {t('Check and continue')}</SubmitButton>
                    </form>
                    {details.errors.email && <p className="mt-3 text-sm text-danger-text">{details.errors.email}</p>}
                    <div className="mt-5 flex flex-wrap items-center justify-between gap-3 text-sm">
                        <button type="button" onClick={send} disabled={wait > 0 || details.processing}
                            className="text-sage-700 underline-offset-2 hover:underline disabled:text-ink-soft disabled:no-underline">
                            {wait > 0 ? t('New code in :seconds s', { seconds: n(wait) }) : t('Send a new code')}
                        </button>
                        <Link href="/checkout/guest/restart" method="post" as="button" className="text-ink-muted hover:underline">{t('Use another email')}</Link>
                    </div>
                    <p className="mt-5 text-xs text-ink-muted">{t('Not in your inbox? Look in spam. Never share this code with anyone.')}</p>
                </>
            )}
            <p className="mt-6 text-center text-xs text-ink-muted">
                {t('We make an account for this email so you can follow your order. Set a password any time with "Forgot password".')}
            </p>
        </AuthCard>
    );
}
