import { Head, Link, useForm } from '@inertiajs/react';
import { FiCheckCircle } from 'react-icons/fi';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import FormField, { inputClass } from '../components/FormField';
import InputError from '../components/InputError';
import { useT } from '../lib/i18n';

/** "This is my work": anyone can tell the team an artwork copies theirs (step 5.2). */
export default function CopyrightReport({ artwork, prefill, sent }) {
    const { t } = useT();
    const form = useForm({ name: prefill.name, email: prefill.email, claim: '', evidence_url: '', confirm: false, website: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post(`/artworks/${artwork.id}/copyright-report`, { preserveScroll: true });
    };

    return (
        <Container className='max-w-2xl py-10'>
            <Head title={t('Report a copyright problem')} />
            <Link href={artwork.url} className='mb-6 flex items-center gap-3 text-sm text-ink-muted hover:underline'>
                {artwork.image_url && <img src={artwork.image_url} alt='' className='h-12 w-12 rounded object-cover' />}
                <span>{artwork.title} · {artwork.artist}</span>
            </Link>
            <h1 className='text-2xl font-semibold md:text-3xl'>{t('Report a copyright problem')}</h1>
            {sent ? (
                <div className='mt-6 rounded-md border border-sage-300 bg-sage-50 p-5' role='status'>
                    <p className='flex items-center gap-2 font-semibold'><FiCheckCircle aria-hidden /> {t('Thank you. Our team will look into it.')}</p>
                    <p className='mt-2 text-sm'>{t('We will email you what we decide. The artist is never told who reported.')}</p>
                    <Link href={artwork.url} className='mt-4 inline-block text-sm underline'>{t('Back to the artwork')}</Link>
                </div>
            ) : (
                <form onSubmit={submit} className='mt-6' noValidate>
                    <p className='mb-6 text-sm text-ink-muted'>{t('If this artwork is yours, or copies your work, tell us here. Only our team reads it. If we find it is a copy, we take it off the shop.')}</p>
                    <FormField id='name' label={t('Your name')} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} maxLength={100} required autoComplete='name' />
                    <FormField id='email' type='email' label={t('Your email')} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} maxLength={150} required autoComplete='email'
                        hint={t('We write to you here about what we decide.')} />
                    <div className='mb-4'>
                        <label htmlFor='claim' className='block text-sm font-medium'>{t('What is the problem?')}</label>
                        <textarea id='claim' rows={6} maxLength={3000} required className={inputClass} value={form.data.claim} onChange={(e) => form.setData('claim', e.target.value)}
                            placeholder={t('For example: this is my painting from 2021. I posted it on my page before, and I never sold it or gave permission.')} />
                        <InputError message={form.errors.claim} className='mt-1' />
                    </div>
                    <FormField id='evidence_url' type='url' label={t('Link to your original (optional)')} value={form.data.evidence_url} onChange={(e) => form.setData('evidence_url', e.target.value)}
                        error={form.errors.evidence_url} maxLength={500} placeholder='https://' hint={t('Where you posted it first, or a folder with your photos of it.')} />
                    {/* Left empty by people; bots fill it in. */}
                    <div className='hidden' aria-hidden='true'>
                        <label htmlFor='website'>Website</label>
                        <input id='website' tabIndex={-1} autoComplete='off' value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                    </div>
                    <label className='mb-1 flex items-start gap-2 text-sm'>
                        <input type='checkbox' className='mt-1' checked={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.checked)} />
                        <span>{t('What I wrote is true, and I am the artist or allowed to act for them.')}</span>
                    </label>
                    <InputError message={form.errors.confirm} className='mb-4' />
                    <Button type='submit' className='mt-4' loading={form.processing}>{t('Send report')}</Button>
                </form>
            )}
        </Container>
    );
}
