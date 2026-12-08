import { router, useForm, usePage } from '@inertiajs/react';
import { FiInfo, FiTag, FiX } from 'react-icons/fi';
import { ApplicationShell } from '../../../components/ArtistApplication';
import { inputClass } from '../../../components/FormField';
import InputError from '../../../components/InputError';
import InputLabel from '../../../components/InputLabel';
import Alert from '../../../components/ui/Alert';
import Button from '../../../components/ui/Button';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

export default function Fee({ steps, profile, fee }) {
    const { t, taka } = useT();
    const { errors: pageErrors } = usePage().props;
    const registration = profile.registration;
    const locked = registration?.locked;
    const total = registration?.fee ?? fee;
    const discount = registration?.discount ?? 0;
    const due = registration?.amount_due ?? fee;

    const coupon = useForm({ coupon: '' });
    // Also shows the message when a coupon stopped working while sending the application.
    const couponError = coupon.errors.coupon ?? pageErrors?.coupon;
    const next = useForm({});

    const apply = (e) => {
        e.preventDefault();
        coupon.post('/artist/apply/fee/coupon', { preserveScroll: true, onSuccess: () => coupon.reset() });
    };
    const removeCoupon = () => router.delete('/artist/apply/fee/coupon', { preserveScroll: true });
    const submit = () => next.post('/artist/apply/fee');

    return (
        <ApplicationShell steps={steps} current="fee" title={t('Registration fee')}
            subtitle={t('A one-time fee to join Borno Bilash as an artist.')}>
            <Card className="mb-6">
                <dl className="divide-y divide-paper-300">
                    <div className="flex items-center justify-between gap-4 py-3">
                        <dt className="text-ink-muted">{t('Registration fee (one time)')}</dt>
                        <dd className="font-medium tabular-nums">{taka(total)}</dd>
                    </div>
                    {discount > 0 && (
                        <div className="flex items-center justify-between gap-4 py-3">
                            <dt className="flex flex-wrap items-center gap-2 text-ink-muted">
                                <FiTag aria-hidden className="text-sage-700" />
                                <span>{t('Coupon')}</span>
                                <span className="rounded bg-sage-50 px-2 py-0.5 font-mono text-sm text-sage-800">{registration.coupon}</span>
                                {!locked && (
                                    <button type="button" onClick={removeCoupon}
                                        className="inline-flex items-center gap-1 text-sm text-ink-muted underline hover:text-danger-text">
                                        <FiX aria-hidden />{t('Remove')}
                                    </button>
                                )}
                            </dt>
                            <dd className="font-medium tabular-nums text-sage-800">− {taka(discount)}</dd>
                        </div>
                    )}
                    <div className="flex items-center justify-between gap-4 py-3 text-lg">
                        <dt className="font-semibold">{t('You owe')}</dt>
                        <dd className="font-semibold tabular-nums">{due > 0 ? taka(due) : t('Nothing, it is free')}</dd>
                    </div>
                </dl>
            </Card>

            {!locked && (
                <Card className="mb-6">
                    <form onSubmit={apply} noValidate>
                        <InputLabel htmlFor="coupon" value={t('Have a coupon code?')} />
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <input id="coupon" name="coupon" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={40}
                                aria-invalid={couponError ? true : undefined} aria-describedby="coupon-help"
                                className={`${inputClass} font-mono uppercase sm:flex-1 ${couponError ? 'border-danger-text' : ''}`}
                                value={coupon.data.coupon} onChange={(e) => coupon.setData('coupon', e.target.value)} />
                            <Button type="submit" variant="outline" className="mt-1 sm:h-auto" loading={coupon.processing}
                                disabled={!coupon.data.coupon.trim()}>{t('Apply')}</Button>
                        </div>
                        <InputError id="coupon-help" message={couponError} className="mt-1" />
                    </form>
                </Card>
            )}

            <Alert tone="info" className="mb-6 flex gap-3">
                <FiInfo aria-hidden className="mt-0.5 shrink-0" />
                <span>
                    {due > 0
                        ? t('You do not pay anything now. The fee is noted as due; our team will tell you how and when to pay, or may waive it, when they review your application.')
                        : t('Your coupon covers the whole fee. You do not need to pay anything.')}
                </span>
            </Alert>

            <div className="flex flex-wrap justify-between gap-3">
                <Button href="/artist/apply/identity" variant="ghost">{t('Back')}</Button>
                <Button onClick={submit} loading={next.processing}>{t('Continue')}</Button>
            </div>
        </ApplicationShell>
    );
}
