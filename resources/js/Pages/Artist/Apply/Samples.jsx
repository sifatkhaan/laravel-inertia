import { router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { FiImage, FiTrash2, FiUpload } from 'react-icons/fi';
import { ApplicationShell } from '../../../components/ArtistApplication';
import InputError from '../../../components/InputError';
import Alert from '../../../components/ui/Alert';
import Button from '../../../components/ui/Button';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

/** Picks files and sends them one by one (phone photos are big; one request each stays under the size limit). */
function useUploader() {
    const [state, setState] = useState(null); // { done, total, percent }
    const [error, setError] = useState(null);

    const upload = async (collection, files) => {
        setError(null);
        const list = Array.from(files);
        for (let i = 0; i < list.length; i++) {
            setState({ done: i, total: list.length, percent: 0 });
            const failed = await new Promise((resolve) => {
                router.post('/artist/apply/media', { collection, file: list[i] }, {
                    forceFormData: true,
                    preserveScroll: true,
                    preserveState: true,
                    onProgress: (p) => setState({ done: i, total: list.length, percent: p?.percentage ?? 0 }),
                    onError: (errors) => resolve(errors.file ?? Object.values(errors)[0]),
                    onSuccess: (page) => resolve(page.props.errors?.file ?? null),
                    onCancel: () => resolve(null),
                });
            });
            if (failed) {
                setError(failed);
                break;
            }
        }
        setState(null);
    };

    return { upload, uploading: state, error };
}

function PickButton({ label, multiple = false, onPick, disabled }) {
    const input = useRef(null);
    return (
        <>
            <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" multiple={multiple} className="sr-only" tabIndex={-1}
                aria-hidden onChange={(e) => { onPick(e.target.files); e.target.value = ''; }} />
            <Button variant="outline" size="sm" disabled={disabled} onClick={() => input.current?.click()}>
                <FiUpload aria-hidden /> {label}
            </Button>
        </>
    );
}

function Thumb({ image, alt, className = '', onRemove, removeLabel }) {
    const { t } = useT();
    return (
        <figure className={`group relative overflow-hidden rounded bg-paper-200 ${className}`}>
            {image.url
                ? <img src={image.url} alt={alt} className="h-full w-full object-cover" />
                : <div className="flex h-full w-full flex-col items-center justify-center gap-1 p-2 text-center text-xs text-ink-muted"><FiImage aria-hidden className="text-lg" />{t('Image is being prepared…')}</div>}
            <button type="button" onClick={onRemove} aria-label={removeLabel}
                className="absolute right-1.5 top-1.5 flex h-8 w-8 items-center justify-center rounded-full bg-white/90 text-danger-text shadow hover:bg-white">
                <FiTrash2 aria-hidden />
            </button>
        </figure>
    );
}

export default function Samples({ steps, profile, limits }) {
    const { t, n } = useT();
    const { errors } = usePage().props;
    const { upload, uploading, error } = useUploader();
    const continueForm = useForm({});
    const portfolio = profile.portfolio;
    const remove = (id) => router.delete(`/artist/apply/media/${id}`, { preserveScroll: true });
    const busy = Boolean(uploading);

    return (
        <ApplicationShell steps={steps} current="samples" title={t('Photos and work')}
            subtitle={t('A photo of you and some of your best work. Our team looks at these when reviewing your application.')}>
            {uploading && (
                <Alert tone="info" className="sticky top-2 z-10 mb-4">
                    {t('Uploading :done of :total… :percent%', { done: n(uploading.done + 1), total: n(uploading.total), percent: n(Math.round(uploading.percent)) })}
                </Alert>
            )}
            {error && <Alert tone="danger" className="mb-4">{error}</Alert>}

            <Card className="mb-6">
                <h2 className="text-xl font-semibold">{t('Your photo')}</h2>
                <p className="mb-4 mt-1 text-sm text-ink-muted">{t('A clear photo of your face. Buyers trust artists they can see.')}</p>
                <div className="flex flex-wrap items-center gap-4">
                    {profile.photo
                        ? <Thumb image={profile.photo} alt={t('Your photo')} className="h-28 w-28 rounded-full" onRemove={() => remove(profile.photo.id)} removeLabel={t('Remove photo')} />
                        : <div className="flex h-28 w-28 items-center justify-center rounded-full bg-paper-200 text-3xl text-ink-soft"><FiImage aria-hidden /></div>}
                    <PickButton label={profile.photo ? t('Change photo') : t('Add photo')} disabled={busy} onPick={(files) => upload('photo', files)} />
                </div>
                <InputError message={errors.photo} className="mt-2" />
            </Card>

            <Card className="mb-6">
                <h2 className="text-xl font-semibold">{t('Cover picture (optional)')}</h2>
                <p className="mb-4 mt-1 text-sm text-ink-muted">{t('A wide picture for the top of your artist page: your studio, or a favourite work.')}</p>
                {profile.cover && <Thumb image={profile.cover} alt={t('Cover picture')} className="mb-4 aspect-[3/1] w-full" onRemove={() => remove(profile.cover.id)} removeLabel={t('Remove cover picture')} />}
                <PickButton label={profile.cover ? t('Change cover') : t('Add cover')} disabled={busy} onPick={(files) => upload('cover', files)} />
            </Card>

            <Card className="mb-6">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 className="text-xl font-semibold">{t('Work samples')}</h2>
                    <span className={`text-sm ${portfolio.length >= limits.min ? 'text-success-text' : 'text-ink-muted'}`}>
                        {t(':count of :max added', { count: n(portfolio.length), max: n(limits.max) })}
                    </span>
                </div>
                <p className="mb-4 mt-1 text-sm text-ink-muted">
                    {t('At least :min photos of finished work, taken in daylight, straight on, without filters. Up to :mb MB each.', { min: n(limits.min), mb: n(limits.mb) })}
                </p>
                {portfolio.length > 0 && (
                    <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {portfolio.map((image, i) => (
                            <Thumb key={image.id} image={image} alt={t('Work sample :number', { number: n(i + 1) })} className="aspect-square"
                                onRemove={() => remove(image.id)} removeLabel={t('Remove work sample :number', { number: n(i + 1) })} />
                        ))}
                    </div>
                )}
                {portfolio.length < limits.max && (
                    <PickButton label={t('Add work samples')} multiple disabled={busy}
                        onPick={(files) => upload('portfolio', Array.from(files).slice(0, limits.max - portfolio.length))} />
                )}
                <InputError message={errors.portfolio} className="mt-2" />
            </Card>

            <div className="flex flex-wrap justify-between gap-3">
                <Button href="/artist/apply/profile" variant="ghost">{t('Back')}</Button>
                <Button loading={continueForm.processing} disabled={busy}
                    onClick={() => continueForm.post('/artist/apply/samples', { preserveScroll: 'errors' })}>
                    {t('Save and continue')}
                </Button>
            </div>
        </ApplicationShell>
    );
}
