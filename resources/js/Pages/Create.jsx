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

export default function Create() {
    const { data, setData, post, errors, processing, reset } = useForm({ title: '', image: null, body: '' })
    const { flash } = usePage().props
    const [fileInputKey, setFileInputKey] = useState(0)

    function onSubmit(e) {
        e.preventDefault()
        post('/blogs', {
            onSuccess: () => {
                reset()
                setFileInputKey((k) => k + 1)
            },
        })
    }

    return (
        <Container className='max-w-3xl py-10 md:py-14'>
            <Head title="New journal post" />
            <PageHeader eyebrow="Journal" title="New post" className='mb-8' />
            <Alert tone="success" className='mb-6'>{flash?.message}</Alert>
            <Card>
                <form onSubmit={onSubmit}>
                    <FormField id="title" label="Title" required value={data.title}
                        onChange={(e) => setData('title', e.target.value)} error={errors.title} />
                    <div className='mb-4'>
                        <InputLabel htmlFor="image" value="Cover image" />
                        <input key={fileInputKey} id="image" type="file" accept="image/*" required
                            onChange={(e) => setData('image', e.target.files[0])}
                            className={`${inputClass} file:mr-3 file:rounded file:border-0 file:bg-paper-200 file:px-3 file:py-1 file:text-sm`} />
                        <InputError message={errors.image} className='mt-1' />
                    </div>
                    <div className='mb-6'>
                        <InputLabel htmlFor="body" value="Text" />
                        <textarea id="body" rows={10} required value={data.body}
                            onChange={(e) => setData('body', e.target.value)} className={inputClass} />
                        <InputError message={errors.body} className='mt-1' />
                    </div>
                    <SubmitButton processing={processing} busyText="Publishing…" block={false}>Publish</SubmitButton>
                </form>
            </Card>
        </Container>
    )
}
