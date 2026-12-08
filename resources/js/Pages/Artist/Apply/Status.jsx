import { FiCheckCircle, FiClock, FiXCircle } from 'react-icons/fi';
import { ApplicationShell } from '../../../components/ArtistApplication';
import Alert from '../../../components/ui/Alert';
import Button from '../../../components/ui/Button';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

const STATES = {
    draft: { icon: FiClock, tone: 'text-ink-muted', title: 'Your application is not finished', text: 'Finish the remaining steps to send it for review.' },
    pending_payment: { icon: FiClock, tone: 'text-warning-text', title: 'Waiting for the registration fee', text: 'Your application will be reviewed once the fee is settled.' },
    pending_review: { icon: FiClock, tone: 'text-info-text', title: 'Your application is being reviewed', text: 'Our team usually replies within 3 working days. We will email you.' },
    approved: { icon: FiCheckCircle, tone: 'text-success-text', title: 'You are a Borno Bilash artist', text: 'Your artist dashboard is ready.' },
    rejected: { icon: FiXCircle, tone: 'text-danger-text', title: 'Your application was not approved', text: 'Please read the reason below, update your application and send it again.' },
    suspended: { icon: FiXCircle, tone: 'text-danger-text', title: 'Your artist account is suspended', text: 'Please contact us to find out more.' },
};

export default function Status({ steps, profile }) {
    const { t, date, taka } = useT();
    const fee = profile.registration;
    const state = STATES[profile.status] ?? STATES.draft;
    const Icon = state.icon;
    const canEdit = ['draft', 'rejected'].includes(profile.status);

    return (
        <ApplicationShell steps={canEdit ? steps : null} current="status" title={t('Your application')}>
            <Card className="mb-6 text-center">
                <Icon aria-hidden className={`mx-auto mb-3 text-5xl ${state.tone}`} />
                <h2 className="text-2xl font-semibold">{t(state.title)}</h2>
                <p className="mx-auto mt-2 max-w-md text-ink-muted">{t(state.text)}</p>
                {profile.submitted_at && <p className="mt-3 text-sm text-ink-muted">{t('Sent on :date', { date: date(profile.submitted_at) })}</p>}
                {profile.status === 'rejected' && profile.rejection_reason && (
                    <Alert tone="danger" className="mx-auto mt-5 max-w-md text-left">{profile.rejection_reason}</Alert>
                )}
                {profile.status === 'suspended' && profile.suspension_reason && (
                    <Alert tone="danger" className="mx-auto mt-5 max-w-md text-left">{profile.suspension_reason}</Alert>
                )}
                {canEdit && <Button href="/artist/apply" className="mt-6">{t('Continue the application')}</Button>}
                {profile.status === 'approved' && <Button href="/artist" className="mt-6">{t('Open my dashboard')}</Button>}
            </Card>

            <Card className="flex items-center gap-4">
                {profile.photo?.url
                    ? <img src={profile.photo.url} alt="" className="h-16 w-16 shrink-0 rounded-full object-cover" />
                    : <div className="h-16 w-16 shrink-0 rounded-full bg-paper-200" aria-hidden />}
                <div className="min-w-0">
                    <p className="text-lg font-semibold">{profile.display_name}</p>
                    <p className="text-sm text-ink-muted">{profile.place}</p>
                </div>
            </Card>

            {fee && (
                <Card className="mt-6 flex flex-wrap items-center justify-between gap-3">
                    <span className="text-ink-muted">{t('Registration fee')}</span>
                    <span className="font-medium">
                        {fee.status === 'paid' ? t('Paid')
                            : fee.amount_due > 0 ? t(':amount due', { amount: taka(fee.amount_due) })
                                : t('Waived')}
                        {fee.coupon && <span className="ml-2 rounded bg-sage-50 px-2 py-0.5 font-mono text-sm text-sage-800">{fee.coupon}</span>}
                    </span>
                </Card>
            )}
        </ApplicationShell>
    );
}
