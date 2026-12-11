import { Head, Link } from '@inertiajs/react'
import { Button, Table, Tag } from 'antd'
import { useT } from '../../../lib/i18n'

const GROUPS = { help: 'Help', legal: 'Legal' }

/** The site's pages (step 6.1). */
export default function PagesIndex({ pages = [] }) {
  const { t, date } = useT()
  const columns = [
    { title: t('Page'), dataIndex: 'title', render: (v, p) => <Link href={`/admin/pages/${p.id}/edit`} className='font-medium hover:underline'>{v}{p.title_bn && <span className='block text-xs text-ink-muted'>{p.title_bn}</span>}</Link> },
    { title: t('Address'), dataIndex: 'slug', render: (v) => <code className='text-xs'>/p/{v}</code>, responsive: ['md'] },
    { title: t('Footer'), dataIndex: 'footer', render: (v) => v ? t(GROUPS[v] ?? v) : '—', responsive: ['md'] },
    { title: t('Status'), dataIndex: 'published', render: (v) => v ? <Tag color='green'>{t('Published')}</Tag> : <Tag>{t('Draft')}</Tag> },
    { title: t('Changed'), dataIndex: 'updated_at', render: (v) => v ? date(v) : '—', responsive: ['lg'] },
  ]
  return (
    <div className='max-w-5xl'>
      <Head title={t('Site pages')} />
      <div className='mb-1 flex flex-wrap items-center justify-between gap-2'>
        <h1 className='text-2xl font-semibold'>{t('Site pages')}</h1>
        <Link href='/admin/pages/create'><Button type='primary'>{t('New page')}</Button></Link>
      </div>
      <p className='mb-4 text-sm text-ink-muted'>{t('Terms, privacy, returns, delivery and other pages. The first versions are drafts written from how the site works: please have a lawyer check Terms, Privacy and the Return policy before launch.')}</p>
      <Table rowKey='id' size='small' columns={columns} dataSource={pages} pagination={false} scroll={{ x: true }} />
    </div>
  )
}
