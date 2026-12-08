import { Head, Link, useForm } from '@inertiajs/react';
import FormField from '../../components/FormField';
import InputLabel from '../../components/InputLabel';
import SubmitButton from '../../components/SubmitButton';

const STATUS_TEXT = {
    'profile-updated': 'Your profile has been saved.',
    'profile-updated-verify-email': 'Saved. We sent a confirmation link to your new email address.',
    'password-updated': 'Your password has been changed.',
};

function Section({ title, subtitle, children }) {
    return (
        <section className="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 className="text-lg font-bold text-gray-800">{title}</h2>
            {subtitle && <p className="text-sm text-gray-600 mt-1 mb-4">{subtitle}</p>}
            {children}
        </section>
    );
}

export default function Edit({ profile, status }) {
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
        <div className="flex justify-center px-4 py-8">
            <Head title="My profile" />
            <div className="w-full max-w-2xl">
                <h1 className="text-2xl font-bold text-gray-800 mb-4">My profile</h1>
                {STATUS_TEXT[status] && (
                    <div className="mb-4 rounded-md bg-green-50 border border-green-200 px-3 py-2 text-sm text-green-700">
                        {STATUS_TEXT[status]}
                    </div>
                )}

                <Section title="Personal details">
                    {!profile.email_verified && (
                        <p className="mb-4 rounded-md bg-yellow-50 border border-yellow-200 px-3 py-2 text-sm text-yellow-800">
                            Your email is not verified yet. <Link href="/verify-email" className="underline">Verify it now</Link>.
                        </p>
                    )}
                    <form onSubmit={saveDetails}>
                        <FormField id="name" label="Full name" autoComplete="name" required
                            value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} error={details.errors.name} />
                        <FormField id="email" type="email" label="Email" autoComplete="email" required
                            hint="If you change it, we will ask you to confirm the new address."
                            value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} error={details.errors.email} />
                        <FormField id="phone" type="tel" label="Mobile number" autoComplete="tel" placeholder="01XXXXXXXXX"
                            value={details.data.phone} onChange={(e) => details.setData('phone', e.target.value)} error={details.errors.phone} />
                        <div className="mb-4">
                            <InputLabel htmlFor="locale" value="Language" />
                            <select id="locale" className="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2"
                                value={details.data.locale} onChange={(e) => details.setData('locale', e.target.value)}>
                                <option value="bn">বাংলা</option>
                                <option value="en">English</option>
                            </select>
                        </div>
                        <SubmitButton processing={details.processing} busyText="Saving…" className="md:w-auto">Save</SubmitButton>
                    </form>
                </Section>

                <Section title="Change password" subtitle="Use at least 8 characters.">
                    <form onSubmit={savePassword}>
                        <FormField id="current_password" type="password" label="Current password" autoComplete="current-password" required
                            value={password.data.current_password} onChange={(e) => password.setData('current_password', e.target.value)}
                            error={password.errors.current_password} />
                        <FormField id="new_password" type="password" label="New password" autoComplete="new-password" required
                            value={password.data.password} onChange={(e) => password.setData('password', e.target.value)}
                            error={password.errors.password} />
                        <FormField id="password_confirmation" type="password" label="Confirm new password" autoComplete="new-password" required
                            value={password.data.password_confirmation} onChange={(e) => password.setData('password_confirmation', e.target.value)}
                            error={password.errors.password_confirmation} />
                        <SubmitButton processing={password.processing} busyText="Saving…" className="md:w-auto">Change password</SubmitButton>
                    </form>
                </Section>
            </div>
        </div>
    );
}
