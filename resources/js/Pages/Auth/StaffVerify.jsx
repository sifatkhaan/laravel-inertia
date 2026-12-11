import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';
import Alert from '../../components/ui/Alert';
import { useT } from '../../lib/i18n';

/** The code step of a team member's sign-in (step 6.4). */
export default function StaffVerify({ email, pending, minutes, trustDays, sendError }) {
    const { t, n } = useT();
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors, reset } = useForm({ code: '', trust: false });
    const [wait, setWait] = useState(pending?.resend_in ?? 0);
    useEffect(() => { setWait(pending?.resend_in ?? 0) }, [pending?.resend_in]);
    useEffect(() => {
        if (wait <= 0) return;
        const id = setTimeout(() => setWait((w) => w - 1), 1000);
        return () => clearTimeout(id);
    }, [wait]);

    const submit = (e) => {
        e.preventDefault();
        post('/admin/verify', { onError: () => reset('code') });
    };

    return (
        <AuthCard title={t('Confirm it’s you')}
            subtitle={t('We sent a 6-digit code to :email. It works for :minutes minutes.', { email, minutes: n(minutes) })}>
            <Alert tone="success" className='mb-4'>{flash?.success}</Alert>
            <Alert tone="danger" className='mb-4'>{sendError}</Alert>
            <form onSubmit={submit}>
                <FormField id="code" label={t('Code')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} autoFocus required
                    value={data.code} onChange={(e) => setData('code', e.target.value.replace(/\D/g, ''))} error={errors.code} />
                <label className='mb-5 flex items-start gap-2 text-sm'>
                    <input type="checkbox" className='mt-1' checked={data.trust} onChange={(e) => setData('trust', e.target.checked)} />
                    <span>{t('Trust this browser for :days days. Only on your own device.', { days: n(trustDays) })}</span>
                </label>
                <SubmitButton processing={processing}>{t('Confirm')}</SubmitButton>
            </form>
            <div className='mt-4 text-center text-sm'>
                <button type='button' disabled={wait > 0} className='underline disabled:no-underline disabled:opacity-60'
                    onClick={() => router.post('/admin/verify/resend', {}, { preserveScroll: true })}>
                    {wait > 0 ? t('Send a new code in :s seconds', { s: n(wait) }) : t('Send a new code')}
                </button>
            </div>
        </AuthCard>
    );
}
