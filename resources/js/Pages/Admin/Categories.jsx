import { Head, router, useForm, usePage } from '@inertiajs/react'
import { Button, Card, Empty, Input, InputNumber, Popconfirm, Select, Switch, Tag } from 'antd'
import { useState } from 'react'
import { useT } from '../../lib/i18n'

function CategoryForm({ category, parentId = null, parents, onDone }) {
  const { t } = useT()
  const { data, setData, post, put, processing, errors } = useForm({
    name: category?.name ?? '', name_bn: category?.name_bn ?? '', parent_id: category?.parent_id ?? parentId,
    sort_order: category?.sort_order ?? 0, is_active: category?.is_active ?? true,
  })
  const save = (e) => {
    e.preventDefault()
    const options = { preserveScroll: true, onSuccess: () => onDone() }
    category ? put(`/admin/categories/${category.id}`, options) : post('/admin/categories', options)
  }
  const error = (key) => errors[key] && <span role='alert' className='mt-1 block text-xs text-danger-text'>{errors[key]}</span>
  return (
    <form onSubmit={save} className='rounded bg-paper-100 p-3'>
      <div className='grid gap-3 sm:grid-cols-2'>
        <label className='block text-sm'><span className='mb-1 block font-medium'>{t('Name (English)')}</span>
          <Input required maxLength={60} value={data.name} onChange={(e) => setData('name', e.target.value)} />{error('name')}</label>
        <label className='block text-sm'><span className='mb-1 block font-medium'>{t('Name (Bangla)')}</span>
          <Input maxLength={60} value={data.name_bn} onChange={(e) => setData('name_bn', e.target.value)} />{error('name_bn')}</label>
        <label className='block text-sm'><span className='mb-1 block font-medium'>{t('Under')}</span>
          <Select className='w-full' value={data.parent_id ?? 0} onChange={(v) => setData('parent_id', v || null)}
            options={[{ value: 0, label: t('None (a main category)') }, ...parents.filter((p) => p.id !== category?.id).map((p) => ({ value: p.id, label: p.name_bn ? `${p.name} · ${p.name_bn}` : p.name }))]} />{error('parent_id')}</label>
        <div className='flex flex-wrap items-end gap-4 text-sm'>
          <label className='flex items-center gap-2'>{t('Order')} <InputNumber min={0} max={999} value={data.sort_order} onChange={(v) => setData('sort_order', v ?? 0)} /></label>
          <label className='flex items-center gap-2'><Switch checked={data.is_active} onChange={(v) => setData('is_active', v)} /> {t('On')}</label>
        </div>
      </div>
      <div className='mt-3 flex gap-2'>
        <Button type='primary' htmlType='submit' loading={processing}>{t('Save')}</Button>
        <Button onClick={onDone}>{t('Cancel')}</Button>
      </div>
    </form>
  )
}

/** Categories and their subcategories, as the shop menu shows them. */
export default function Categories({ categories = [] }) {
  const { t, n } = useT()
  const { errors } = usePage().props
  const [open, setOpen] = useState(null) // a category id, 'new', or 'new-<parent id>'
  const close = () => setOpen(null)
  const row = (c) => (open === c.id ? <CategoryForm key={c.id} category={c} parents={categories} onDone={close} /> : (
    <div key={c.id} className='flex flex-wrap items-center justify-between gap-2 py-2'>
      <p className='min-w-0'>
        <span className={c.parent_id ? '' : 'text-base font-semibold'}>{c.name}</span>{c.name_bn && <span className='text-ink-muted'> · {c.name_bn}</span>}{' '}
        {!c.is_active && <Tag>{t('Off')}</Tag>}
        <span className='text-xs text-ink-muted'>{t(':count artworks', { count: n(c.artworks) })}</span>
      </p>
      <div className='flex gap-2'>
        <Button size='small' onClick={() => setOpen(c.id)}>{t('Edit')}</Button>
        {c.artworks === 0 && !c.children?.length && (
          <Popconfirm title={t('Remove this category?')} okText={t('Remove')} cancelText={t('Cancel')} onConfirm={() => router.delete(`/admin/categories/${c.id}`, { preserveScroll: true })}>
            <Button size='small' danger>{t('Remove')}</Button>
          </Popconfirm>
        )}
      </div>
    </div>
  ))
  return (
    <div className='max-w-3xl'>
      <Head title={t('Categories')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Categories')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('A category that is off is hidden from the menu and from artists\' choices; its artworks stay in the shop. One with artworks can\'t be removed.')}</p>
      {errors?.category && <p role='alert' className='mb-4 text-sm text-danger-text'>{errors.category}</p>}
      {categories.length === 0 && <Card className='mb-4'><Empty description={t('No categories yet.')} /></Card>}
      <div className='space-y-4'>
        {categories.map((c) => (
          <Card key={c.id} size='small'>
            {row(c)}
            <div className='ml-2 border-l border-paper-300 pl-4'>
              {c.children.map(row)}
              {open === `new-${c.id}`
                ? <CategoryForm parentId={c.id} parents={categories} onDone={close} />
                : <Button size='small' type='link' className='!px-0' onClick={() => setOpen(`new-${c.id}`)}>{t('Add a subcategory')}</Button>}
            </div>
          </Card>
        ))}
        {open === 'new' ? <Card size='small'><CategoryForm parents={categories} onDone={close} /></Card> : <Button onClick={() => setOpen('new')}>{t('Add a category')}</Button>}
      </div>
    </div>
  )
}
