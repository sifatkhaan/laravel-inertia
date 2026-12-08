import { Head, Link } from '@inertiajs/react'
import Container from '../components/ui/Container'
import PageHeader from '../components/ui/PageHeader'
import Pagination from '../components/ui/Pagination'

export const formatDate = (value) => new Date(value).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })

const excerpt = (text, limit = 280) => {
  if (text.length <= limit) return text
  return text.slice(0, text.lastIndexOf(' ', limit)).trim() + '…'
}

export default function Blog({ blogs }) {
  return (
    <Container className='py-10 md:py-14'>
      <Head title="Journal" />
      <PageHeader eyebrow="Journal" title="Stories from the studio" subtitle="Techniques, inspiration and the people behind the work." className='mb-12' />

      <div className='space-y-14 md:space-y-20'>
        {blogs.data.map((blog, index) => (
          <article key={blog.id} className={`grid items-center gap-6 md:grid-cols-2 md:gap-12 ${index % 2 ? 'md:[&>*:first-child]:order-2' : ''}`}>
            <Link href={`/blogs/${blog.id}`} className='group block overflow-hidden rounded-md bg-paper-200'>
              <img src={`/storage/${blog.image}`} alt="" loading="lazy" className='aspect-[4/3] w-full object-cover transition duration-400 group-hover:scale-[1.02]' />
            </Link>
            <div>
              <time dateTime={blog.created_at} className='text-sm text-ink-muted'>{formatDate(blog.created_at)}</time>
              <h2 className='mt-2 text-3xl font-semibold leading-tight md:text-4xl'>
                <Link href={`/blogs/${blog.id}`} className='hover:text-sage-700'>{blog.title}</Link>
              </h2>
              <p className='mt-4 leading-relaxed text-ink-muted'>{excerpt(blog.body)}</p>
              <Link href={`/blogs/${blog.id}`} className='link mt-4 inline-block text-sm font-medium'>Read more</Link>
            </div>
          </article>
        ))}
      </div>

      <Pagination links={blogs.links} className='mt-16' />
    </Container>
  )
}
