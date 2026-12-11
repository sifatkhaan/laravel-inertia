import { Head, Link, router } from '@inertiajs/react'
import { Button, Empty, Table } from 'antd'
import { useT } from '../../lib/i18n'

/** The journal's posts for the team (step 6.1). */
export default function Blogs({ posts }) {
  const { t, date } = useT()
  const remove = (p) => window.confirm(t('Remove “:title”? This can’t be undone.', { title: p.title })) && router.delete(`/blogs/${p.id}`, { preserveScroll: true })
  const columns = [
    { title: '', dataIndex: 'image_url', width: 72, render: (v) => v ? <img src={v} alt='' className='h-12 w-16 rounded object-cover' /> : null },
    { title: t('Title'), dataIndex: 'title', render: (v, p) => <Link href={`/blogs/${p.id}`} className='font-medium hover:underline'>{v}</Link> },
    { title: t('Date'), dataIndex: 'created_at', render: (v) => v ? date(v) : '—', responsive: ['md'] },
    { title: '', key: 'a', render: (_, p) => (
      <span className='flex gap-2'>
        <Link href={`/blogs/${p.id}/edit`}><Button size='small'>{t('Edit')}</Button></Link>
        <Button size='small' danger onClick={() => remove(p)}>{t('Remove')}</Button>
      </span>
    ) },
  ]
  return (
    <div className='max-w-5xl'>
      <Head title={t('Journal')} />
      <div className='mb-4 flex flex-wrap items-center justify-between gap-2'>
        <h1 className='text-2xl font-semibold'>{t('Journal')}</h1>
        <Link href='/blogs/create'><Button type='primary'>{t('New post')}</Button></Link>
      </div>
      {(posts.data ?? []).length === 0 ? <Empty description={t('No posts yet.')} />
        : <Table rowKey='id' size='small' columns={columns} dataSource={posts.data} pagination={false} scroll={{ x: true }} />}
      {posts.links?.length > 3 && (
        <div className='mt-4 flex flex-wrap gap-2'>
          {posts.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`rounded border px-2 py-1 text-sm ${l.active ? 'border-sage-600' : 'border-paper-300'}`}>{l.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>)}
        </div>
      )}
    </div>
  )
}
