import { useState } from 'react';
import { FiEye, FiEyeOff } from 'react-icons/fi';
import { useT } from '../lib/i18n';
import InputError from './InputError';
import InputLabel from './InputLabel';

export const inputClass = 'mt-1 block w-full rounded border border-paper-400 bg-white px-3 py-2 text-ink shadow-sm '
    + 'placeholder:text-ink-soft focus:border-sage-600 focus:outline-none focus:ring-2 focus:ring-sage-200 '
    + 'disabled:cursor-not-allowed disabled:bg-paper-100 disabled:text-ink-muted';

/** Label + input + error, for the plain HTML forms on account pages. Password fields get a show/hide button. */
export default function FormField({ id, label, error, hint, className = '', type = 'text', ...inputProps }) {
    const { t } = useT();
    const [visible, setVisible] = useState(false);
    const isPassword = type === 'password';

    return (
        <div className={`mb-4 ${className}`}>
            <InputLabel htmlFor={id} value={label} />
            <div className="relative">
                <input
                    id={id}
                    name={id}
                    type={isPassword && visible ? 'text' : type}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error || hint ? `${id}-help` : undefined}
                    className={`${inputClass} ${error ? 'border-danger-text' : ''} ${isPassword ? 'pr-11' : ''}`}
                    {...inputProps}
                />
                {isPassword && (
                    <button
                        type="button"
                        onClick={() => setVisible((v) => !v)}
                        aria-label={visible ? t('Hide password') : t('Show password')}
                        aria-pressed={visible}
                        aria-controls={id}
                        className="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r text-lg text-ink-muted hover:text-ink"
                    >
                        {visible ? <FiEyeOff aria-hidden /> : <FiEye aria-hidden />}
                    </button>
                )}
            </div>
            {hint && !error && <p id={`${id}-help`} className="mt-1 text-xs text-ink-muted">{hint}</p>}
            <InputError id={`${id}-help`} message={error} className="mt-1" />
        </div>
    );
}
