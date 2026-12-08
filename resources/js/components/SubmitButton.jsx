export default function SubmitButton({ processing, children, busyText, className = '' }) {
    return (
        <button
            type="submit"
            disabled={processing}
            className={`w-full rounded-md bg-lime-700 px-4 py-2 font-semibold text-white hover:bg-lime-800 disabled:opacity-50 ${className}`}
        >
            {processing ? (busyText ?? 'Please wait…') : children}
        </button>
    );
}
