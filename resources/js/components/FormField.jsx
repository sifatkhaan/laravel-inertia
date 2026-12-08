import InputError from './InputError';
import InputLabel from './InputLabel';

export const inputClass = 'mt-1 block w-full rounded border border-paper-400 bg-white px-3 py-2 text-ink shadow-sm '
    + 'placeholder:text-ink-soft focus:border-sage-600 focus:outline-none focus:ring-2 focus:ring-sage-200';

/** Label + input + error, for the plain HTML forms on account pages. */
export default function FormField({ id, label, error, hint, className = '', ...inputProps }) {
    return (
        <div className={`mb-4 ${className}`}>
            <InputLabel htmlFor={id} value={label} />
            <input
                id={id}
                name={id}
                aria-invalid={error ? true : undefined}
                aria-describedby={error || hint ? `${id}-help` : undefined}
                className={`${inputClass} ${error ? 'border-danger-text' : ''}`}
                {...inputProps}
            />
            {hint && !error && <p id={`${id}-help`} className="mt-1 text-xs text-ink-muted">{hint}</p>}
            <InputError id={`${id}-help`} message={error} className="mt-1" />
        </div>
    );
}
