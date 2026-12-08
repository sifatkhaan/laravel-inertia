import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { FiCamera, FiCheckCircle, FiLock } from 'react-icons/fi';
import { ApplicationShell } from '../../../components/ArtistApplication';
import FormField from '../../../components/FormField';
import InputError from '../../../components/InputError';
import Alert from '../../../components/ui/Alert';
import Button from '../../../components/ui/Button';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

/** One side of the card: pick or take a photo, preview it before sending. */
function CardSide({ side, label, saved, file, onPick, error }) {
    const { t } = useT();
    const input = useRef(null);
    const [preview, setPreview] = useState(null);

    useEffect(() => {
        if (!file) return setPreview(null);
        const url = URL.createObjectURL(file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    return (
        <div>
            <p className="mb-2 text-sm font-medium text-ink">{label}</p>
            <div className="flex aspect-[85/54] items-center justify-center overflow-hidden rounded border border-dashed border-paper-400 bg-paper-100">
                {preview
                    ? <img src={preview} alt={label} className="h-full w-full object-contain" />
                    : saved
                        ? <span className="flex flex-col items-center gap-1 text-sm text-success-text"><FiCheckCircle aria-hidden className="text-2xl" />{t('Saved')}</span>
                        : <FiCamera aria-hidden className="text-3xl text-ink-soft" />}
            </div>
            <input ref={input} id={`nid_${side}`} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only"
                onChange={(e) => onPick(e.target.files[0] ?? null)} aria-describedby={error ? `nid_${side}-error` : undefined} />
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <Button variant="outline" size="sm" onClick={() => input.current?.click()}>
                    <FiCamera aria-hidden /> {saved || file ? t('Replace photo') : t('Add photo')}
                </Button>
                {saved && !file && (
                    <a href={`/artist/apply/identity/document/${side}`} target="_blank" rel="noopener noreferrer" className="link text-sm">{t('View saved photo')}</a>
                )}
            </div>
            <InputError id={`nid_${side}-error`} message={error} className="mt-1" />
        </div>
    );
}

export default function Identity({ steps, profile }) {
    const { t, n } = useT();
    const saved = profile.identity;
    const { data, setData, post, processing, errors, progress } = useForm({
        nid_number: '', // saved values are never sent back to the browser
        name_on_nid: saved?.name_on_nid ?? '',
        date_of_birth: '',
        front: null,
        back: null,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/artist/apply/identity', { forceFormData: true, preserveScroll: 'errors' });
    };

    return (
        <ApplicationShell steps={steps} current="identity" title={t('Identity check')}
            subtitle={t('We check every artist before money is sent, so buyers and artists are protected from fraud.')}>
            <Alert tone="info" className="mb-6 flex gap-3">
                <FiLock aria-hidden className="mt-0.5 shrink-0" />
                <span>{t('Your NID is stored encrypted and is never shown to buyers. Only our verification team can open it.')}</span>
            </Alert>

            <form onSubmit={submit} noValidate>
                <Card className="mb-6">
                    <FormField id="nid_number" label={t('NID number')} required={!saved?.masked_number} inputMode="numeric" autoComplete="off" spellCheck={false}
                        placeholder={saved?.masked_number ? t('Saved: :number', { number: saved.masked_number }) : ''}
                        hint={saved?.masked_number ? t('Leave empty to keep the saved number.') : t('10, 13 or 17 digits, as printed on the card.')}
                        value={data.nid_number} onChange={(e) => setData('nid_number', e.target.value)} error={errors.nid_number} />
                    <FormField id="name_on_nid" label={t('Name as on the NID')} required autoComplete="name"
                        value={data.name_on_nid} onChange={(e) => setData('name_on_nid', e.target.value)} error={errors.name_on_nid} />
                    <FormField id="date_of_birth" type="date" label={t('Date of birth')} required={!saved?.has_birth_date} autoComplete="bday"
                        hint={saved?.has_birth_date ? t('Saved. Leave empty to keep it.') : t('You must be 18 or older.')}
                        value={data.date_of_birth} onChange={(e) => setData('date_of_birth', e.target.value)} error={errors.date_of_birth} />
                </Card>

                <Card className="mb-6">
                    <h2 className="text-xl font-semibold">{t('Photos of your NID')}</h2>
                    <p className="mb-4 mt-1 text-sm text-ink-muted">{t('Both sides, flat on a table, in daylight, with all four corners and every word readable.')}</p>
                    <div className="grid gap-6 sm:grid-cols-2">
                        <CardSide side="front" label={t('Front side')} saved={saved?.front} file={data.front} onPick={(f) => setData('front', f)} error={errors.front} />
                        <CardSide side="back" label={t('Back side')} saved={saved?.back} file={data.back} onPick={(f) => setData('back', f)} error={errors.back} />
                    </div>
                </Card>

                {progress && <Alert tone="info" className="mb-4">{t('Uploading… :percent%', { percent: n(Math.round(progress.percentage ?? 0)) })}</Alert>}

                <div className="flex flex-wrap justify-between gap-3">
                    <Button href="/artist/apply/payout" variant="ghost">{t('Back')}</Button>
                    <Button type="submit" loading={processing}>{t('Save and continue')}</Button>
                </div>
            </form>
        </ApplicationShell>
    );
}
