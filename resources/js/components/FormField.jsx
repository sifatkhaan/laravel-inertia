import InputError from './InputError';
import InputLabel from './InputLabel';

/** Label + input + error, for the plain HTML forms on account pages. */
export default function FormField({ id, label, error, hint, className = '', ...inputProps }) {
    return (
        <div className={`mb-4 ${className}`}>
            <InputLabel htmlFor={id} value={label} />
            <input
                id={id}
                name={id}
                className="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-lime-600 focus:ring-lime-600"
                {...inputProps}
            />
            {hint && !error && <p className="mt-1 text-xs text-gray-500">{hint}</p>}
            <InputError message={error} className="mt-1" />
        </div>
    );
}
