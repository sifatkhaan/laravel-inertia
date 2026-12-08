import { Link, useForm, usePage } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import SubmitButton from '../../components/SubmitButton';

export default function VerifyEmail({ status }) {
    const { auth } = usePage().props;
    const { post, processing } = useForm({});

    const submit = (e) => {
        e.preventDefault();
        post('/email/verification-notification');
    };

    return (
        <AuthCard
            title="Check your email"
            subtitle={`We sent a confirmation link to ${auth?.user?.email}. Click it to verify your email address.`}
            status={status === 'verification-link-sent' ? 'A new confirmation link has been sent.' : null}
        >
            <p className="text-sm text-ink-muted mb-4">
                Didn't get it? Check your spam folder, or send it again.
            </p>
            <form onSubmit={submit}>
                <SubmitButton processing={processing} busyText="Sending…">Send the link again</SubmitButton>
            </form>
            <div className="mt-5 flex justify-between text-sm">
                <Link href="/profile" className="text-sage-700 hover:underline">Wrong email? Change it</Link>
                <Link href="/logout" method="post" as="button" className="text-ink-muted hover:underline">Log out</Link>
            </div>
        </AuthCard>
    );
}
