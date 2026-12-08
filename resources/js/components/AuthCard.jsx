import { Head } from '@inertiajs/react';

/** Centered card used by the sign-in, sign-up and password pages. */
export default function AuthCard({ title, subtitle, status, children }) {
    return (
        <div className="flex justify-center px-4 py-10 md:py-16">
            <Head title={title} />
            <div className="w-full max-w-md bg-white rounded-lg shadow-md p-6 md:p-8">
                <h1 className="text-2xl font-bold text-gray-800">{title}</h1>
                {subtitle && <p className="text-sm text-gray-600 mt-1">{subtitle}</p>}
                {status && (
                    <div className="mt-4 rounded-md bg-green-50 border border-green-200 px-3 py-2 text-sm text-green-700">
                        {status}
                    </div>
                )}
                <div className="mt-5">{children}</div>
            </div>
        </div>
    );
}
