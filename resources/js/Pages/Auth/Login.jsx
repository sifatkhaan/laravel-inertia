import { Link, useForm } from '@inertiajs/react';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';

export default function Login({ status }) {
    const { data, setData, post, processing, errors } = useForm({ login: '', password: '', remember: false });

    const submit = (e) => {
        e.preventDefault();
        post('/login', { onFinish: () => setData('password', '') });
    };

    return (
        <AuthCard title="Log in" subtitle="Welcome back to Borno Bilash" status={status}>
            <form onSubmit={submit}>
                <FormField
                    id="login" label="Email or mobile number" autoComplete="username" autoFocus required
                    value={data.login} onChange={(e) => setData('login', e.target.value)} error={errors.login}
                />
                <FormField
                    id="password" type="password" label="Password" autoComplete="current-password" required
                    value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password}
                />
                <div className="flex items-center justify-between mb-4 text-sm">
                    <label className="flex items-center gap-2 text-gray-700">
                        <input type="checkbox" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)} />
                        Remember me
                    </label>
                    <Link href="/forgot-password" className="text-lime-700 hover:underline">Forgot password?</Link>
                </div>
                <SubmitButton processing={processing} busyText="Logging in…">Log in</SubmitButton>
            </form>
            <p className="mt-5 text-center text-sm text-gray-600">
                New here? <Link href="/register" className="text-lime-700 font-semibold hover:underline">Create an account</Link>
            </p>
        </AuthCard>
    );
}
