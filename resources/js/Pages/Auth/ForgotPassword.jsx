import { Link, useForm } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';

export default function ForgotPassword({ status }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    const submit = (e) => {
        e.preventDefault();
        post('/forgot-password');
    };

    return (
        <AuthCard title="Forgot password" subtitle="Enter your email and we will send you a link to choose a new password." status={status}>
            <form onSubmit={submit}>
                <FormField id="email" type="email" label="Email" autoComplete="email" autoFocus required
                    value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} />
                <SubmitButton processing={processing} busyText="Sending…">Send reset link</SubmitButton>
            </form>
            <p className="mt-5 text-center text-sm">
                <Link href="/login" className="text-sage-700 hover:underline">Back to log in</Link>
            </p>
        </AuthCard>
    );
}
