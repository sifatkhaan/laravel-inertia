import { Head, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import FormField, { inputClass } from '../components/FormField'
import InputError from '../components/InputError'
import InputLabel from '../components/InputLabel'
import SubmitButton from '../components/SubmitButton'
import Alert from '../components/ui/Alert'
import Card from '../components/ui/Card'
import Container from '../components/ui/Container'
import PageHeader from '../components/ui/PageHeader'
import { useT } from '../lib/i18n'

/** Writing a journal post, or changing one (step 6.1). */
export default function Create({ blog = null }) {
    const { data, setData, post, errors, processing, reset } = useForm({ title: blog?.title ?? '', image: null, body: blog?.body ?? '', ...(blog ? { _method: 'put' } : {}) })
    const { flash } = usePage().props
    const [fileInputKey, setFileInputKey] = useState(0)
    const { t } = useT()

    function onSubmit(e) {
        e.preventDefault()
        post(blog ? `/blogs/${blog.id}` : '/blogs', {
            forceFormData: true,
            onSuccess: () => {
                if (!blog) reset()
                setFileInputKey((k) => k + 1)
            },
        })
    }

    return (
        <Container className='max-w-3xl py-10 md:py-14'>
            <Head title={blog ? t('Edit post') : t('New journal post')} />
            <PageHeader eyebrow={t('Journal')} title={blog ? t('Edit post') : t('New post')} className='mb-8' />
            <Alert tone="success" className='mb-6'>{flash?.message}</Alert>
            <Card>
                <form onSubmit={onSubmit}>
                    <FormField id="title" label={t('Title')} required value={data.title}
                        onChange={(e) => setData('title', e.target.value)} error={errors.title} />
                    <div className='mb-4'>
                        <InputLabel htmlFor="image" value={t('Cover image')} />
                        {blog?.image_url && <img src={blog.image_url} alt='' className='mb-2 h-24 rounded object-cover' />}
                        <input key={fileInputKey} id="image" type="file" accept="image/jpeg,image/png,image/webp" required={!blog}
                            onChange={(e) => setData('image', e.target.files[0])}
                            className={`${inputClass} file:mr-3 file:rounded file:border-0 file:bg-paper-200 file:px-3 file:py-1 file:text-sm`} />
                        <InputError message={errors.image} className='mt-1' />
                    </div>
                    <div className='mb-6'>
                        <InputLabel htmlFor="body" value={t('Text')} />
                        <textarea id="body" rows={10} required value={data.body}
                            onChange={(e) => setData('body', e.target.value)} className={inputClass} />
                        <InputError message={errors.body} className='mt-1' />
                    </div>
                    <SubmitButton processing={processing} busyText={blog ? t('Saving…') : t('Publishing…')} block={false}>{blog ? t('Save post') : t('Publish')}</SubmitButton>
                </form>
            </Card>
        </Container>
    )
}
