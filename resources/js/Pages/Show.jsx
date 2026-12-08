import { Head, Link } from '@inertiajs/react'
import Container from '../components/ui/Container'
import { useT } from '../lib/i18n'

export default function Show({ blog }) {
    const { t, date } = useT()
    return (
        <Container as="article" className='max-w-3xl py-10 md:py-14'>
            <Head title={blog.title} />
            <Link href="/blog-list" className='link text-sm'>← {t('Journal')}</Link>
            <h1 className='mt-6 text-4xl font-semibold leading-tight md:text-5xl'>{blog.title}</h1>
            <time dateTime={blog.created_at} className='mt-3 block text-sm text-ink-muted'>{date(blog.created_at)}</time>
            <img src={`/storage/${blog.image}`} alt="" className='mt-8 w-full rounded-md object-cover' />
            <div className='mt-8 whitespace-pre-line text-lg leading-relaxed'>{blog.body}</div>
        </Container>
    )
}
