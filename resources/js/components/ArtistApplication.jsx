import { Head, Link } from '@inertiajs/react';
import { FiCheck } from 'react-icons/fi';
import { useT } from '../lib/i18n';
import { inputClass } from './FormField';
import InputError from './InputError';
import InputLabel from './InputLabel';
import Container from './ui/Container';
import PageHeader from './ui/PageHeader';

const STEP_LABELS = { profile: 'Your profile', samples: 'Photos and work', payout: 'Payment details', identity: 'Identity', fee: 'Registration fee', agreement: 'Agreement' };
const STEP_URLS = { profile: '/artist/apply/profile', samples: '/artist/apply/samples', payout: '/artist/apply/payout', identity: '/artist/apply/identity', fee: '/artist/apply/fee', agreement: '/artist/apply/agreement' };

/** Numbered steps at the top of the artist application; finished steps can be revisited. */
export function ApplicationSteps({ steps, current }) {
    const { t, n } = useT();
    const currentIndex = steps.findIndex((step) => step.key === current);

    return (
        <ol className="mb-8 grid grid-cols-7 gap-1.5 text-xs sm:grid-cols-6 sm:gap-2 sm:text-sm" aria-label={t('Application steps')}>
            {steps.map((step, index) => {
                const isCurrent = step.key === current;
                // A step can be opened once every step before it is done.
                const reachable = steps.slice(0, index).every((s) => s.done);
                const badge = (
                    <span className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold ${
                        isCurrent ? 'bg-sage-700 text-white' : step.done ? 'bg-sage-100 text-sage-800' : 'bg-paper-200 text-ink-muted'}`}>
                        {step.done && !isCurrent ? <FiCheck aria-hidden /> : n(index + 1)}
                    </span>
                );
                const body = (
                    <>
                        {badge}
                        <span className={`leading-tight ${isCurrent ? 'font-semibold text-ink' : 'sr-only text-ink-muted sm:not-sr-only'}`}>{t(STEP_LABELS[step.key])}</span>
                    </>
                );
                return (
                    <li key={step.key} className={`border-t-2 pt-3 ${isCurrent ? "col-span-2 sm:col-span-1" : ""} ${index <= currentIndex ? 'border-sage-600' : 'border-paper-300'}`}>
                        {reachable && !isCurrent ? (
                            <Link href={STEP_URLS[step.key]} className="flex flex-col items-start gap-2 hover:text-ink sm:flex-row sm:items-center">{body}</Link>
                        ) : (
                            <span className="flex flex-col items-start gap-2 sm:flex-row sm:items-center" aria-current={isCurrent ? 'step' : undefined}>{body}</span>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

/** Page frame for each application step. */
export function ApplicationShell({ steps, current, title, subtitle, children }) {
    const { t } = useT();
    return (
        <Container className="max-w-3xl py-10 md:py-14">
            <Head title={`${title} · ${t('Become an artist')}`} />
            <PageHeader eyebrow={t('Become an artist')} title={title} subtitle={subtitle} className="mb-8" />
            {steps && <ApplicationSteps steps={steps} current={current} />}
            {children}
        </Container>
    );
}

export function TextAreaField({ id, label, error, hint, className = '', ...props }) {
    return (
        <div className={`mb-4 ${className}`}>
            <InputLabel htmlFor={id} value={label} />
            <textarea id={id} name={id} rows={5} aria-invalid={error ? true : undefined}
                aria-describedby={error || hint ? `${id}-help` : undefined}
                className={`${inputClass} ${error ? 'border-danger-text' : ''}`} {...props} />
            {hint && !error && <p id={`${id}-help`} className="mt-1 text-xs text-ink-muted">{hint}</p>}
            <InputError id={`${id}-help`} message={error} className="mt-1" />
        </div>
    );
}

export function SelectField({ id, label, error, options, placeholder, className = '', ...props }) {
    return (
        <div className={`mb-4 ${className}`}>
            <InputLabel htmlFor={id} value={label} />
            <select id={id} name={id} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-help` : undefined}
                className={`${inputClass} ${error ? 'border-danger-text' : ''}`} {...props}>
                <option value="">{placeholder}</option>
                {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
            <InputError id={`${id}-help`} message={error} className="mt-1" />
        </div>
    );
}
