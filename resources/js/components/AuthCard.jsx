import { Head } from '@inertiajs/react';
import Alert from './ui/Alert';
import Card from './ui/Card';

/** Centered card used by the sign-in, sign-up and password pages. */
export default function AuthCard({ title, subtitle, status, children }) {
    return (
        <div className="flex justify-center px-4 py-12 md:py-20">
            <Head title={title} />
            <Card className="w-full max-w-md md:p-8">
                <h1 className="text-3xl font-semibold">{title}</h1>
                {subtitle && <p className="mt-2 text-sm text-ink-muted">{subtitle}</p>}
                {status && <Alert tone="success" className="mt-4">{status}</Alert>}
                <div className="mt-6">{children}</div>
            </Card>
        </div>
    );
}
