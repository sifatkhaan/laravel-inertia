import { Head, router, useForm } from '@inertiajs/react'
import { Button, Card, Empty, Input, InputNumber, Switch, Tag } from 'antd'
import { useState } from 'react'
import { useT } from '../../lib/i18n'

function BannerForm({ banner, onDone }) {
  const { t } = useT()
  const { data, setData, post, processing, errors, progress } = useForm({
    title: banner?.title ?? '', title_bn: banner?.title_bn ?? '', subtitle: banner?.subtitle ?? '', subtitle_bn: banner?.subtitle_bn ?? '',
    link_url: banner?.link_url ?? '', button_text: banner?.button_text ?? '', button_text_bn: banner?.button_text_bn ?? '',
    sort_order: banner?.sort_order ?? 0, is_active: banner?.is_active ?? true, starts_at: banner?.starts_at ?? '', ends_at: banner?.ends_at ?? '',
    image: null, ...(banner ? { _method: 'put' } : {}),
  })
  const save = (e) => {
    e.preventDefault()
    post(banner ? `/admin/banners/${banner.id}` : '/admin/banners', { forceFormData: true, preserveScroll: true, onSuccess: () => onDone?.() })
  }
  const f = (key, label, props = {}) => (
    <label className='mb-3 block text-sm'>
      <span className='mb-1 block font-medium'>{label}</span>
      <Input value={data[key]} onChange={(e) => setData(key, e.target.value)} {...props} />
      {errors[key] && <span className='mt-1 block text-xs text-danger-text'>{errors[key]}</span>}
    </label>
  )
  return (
    <form onSubmit={save}>
      <div className='grid gap-x-4 sm:grid-cols-2'>
        {f('title', t('Title (English)'), { maxLength: 120 })}
        {f('title_bn', t('Title (Bangla)'), { maxLength: 120 })}
        {f('subtitle', t('Line under it (English)'), { maxLength: 200 })}
        {f('subtitle_bn', t('Line under it (Bangla)'), { maxLength: 200 })}
        {f('link_url', t('Opens (optional)'), { placeholder: '/shop?kind=painting', maxLength: 255 })}
        {f('button_text', t('Button (English)'), { maxLength: 40 })}
        {f('button_text_bn', t('Button (Bangla)'), { maxLength: 40 })}
        <label className='mb-3 block text-sm'>
          <span className='mb-1 block font-medium'>{t('Picture')}{banner ? ` (${t('optional')})` : ''}</span>
          <input type='file' accept='image/jpeg,image/png,image/webp' onChange={(e) => setData('image', e.target.files[0])} />
          <span className='mt-1 block text-xs text-ink-muted'>{t('Wide picture, at least 1000 × 350 pixels.')}</span>
          {progress && <span className='block text-xs'>{progress.percentage}%</span>}
          {errors.image && <span className='mt-1 block text-xs text-danger-text'>{errors.image}</span>}
        </label>
        {f('starts_at', t('Show from (optional)'), { type: 'datetime-local' })}
        {f('ends_at', t('Show until (optional)'), { type: 'datetime-local' })}
      </div>
      <div className='flex flex-wrap items-center gap-4 text-sm'>
        <label className='flex items-center gap-2'><Switch checked={data.is_active} onChange={(v) => setData('is_active', v)} /> {t('On')}</label>
        <label className='flex items-center gap-2'>{t('Order')} <InputNumber min={0} max={99} value={data.sort_order} onChange={(v) => setData('sort_order', v ?? 0)} /></label>
        <Button type='primary' htmlType='submit' loading={processing}>{banner ? t('Save') : t('Add banner')}</Button>
      </div>
      {errors.link_url && <p className='mt-2 text-xs text-danger-text'>{t('Use a path on this site (starting with /) or an https address.')}</p>}
    </form>
  )
}

/** Banners at the top of the home page (step 6.1). */
export default function Banners({ banners = [], max }) {
  const { t } = useT()
  const [editing, setEditing] = useState(null)
  const [adding, setAdding] = useState(false)
  const remove = (b) => window.confirm(t('Remove this banner?')) && router.delete(`/admin/banners/${b.id}`, { preserveScroll: true })
  return (
    <div className='max-w-4xl'>
      <Head title={t('Home banners')} />
      <h1 className='mb-1 text-2xl font-semibold'>{t('Home banners')}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Shown at the top of the home page, one after another. Without banners the newest artwork is shown there.')}</p>
      {banners.length === 0 && !adding && <Card className='mb-4'><Empty description={t('No banners yet.')} /></Card>}
      <div className='space-y-4'>
        {banners.map((b) => (
          <Card key={b.id} size='small'>
            {editing === b.id ? <BannerForm banner={b} onDone={() => setEditing(null)} /> : (
              <div className='flex flex-wrap gap-4'>
                {b.image_url && <img src={b.image_url} alt='' className='h-24 w-48 rounded object-cover' />}
                <div className='min-w-0 flex-1'>
                  <p className='font-semibold'>{b.title} {b.showing ? <Tag color='green'>{t('Showing')}</Tag> : <Tag>{t('Not showing')}</Tag>}</p>
                  {b.subtitle && <p className='text-sm text-ink-muted'>{b.subtitle}</p>}
                  {b.link_url && <p className='text-xs'><code>{b.link_url}</code></p>}
                  <div className='mt-2 flex gap-2'>
                    <Button size='small' onClick={() => setEditing(b.id)}>{t('Edit')}</Button>
                    <Button size='small' danger onClick={() => remove(b)}>{t('Remove')}</Button>
                  </div>
                </div>
              </div>
            )}
          </Card>
        ))}
        {adding
          ? <Card size='small' title={t('New banner')}><BannerForm onDone={() => setAdding(false)} /></Card>
          : banners.length < max && <Button onClick={() => setAdding(true)}>{t('Add a banner')}</Button>}
      </div>
    </div>
  )
}
