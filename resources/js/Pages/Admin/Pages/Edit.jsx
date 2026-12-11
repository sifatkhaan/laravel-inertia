import { Head, Link, useForm } from '@inertiajs/react'
import { Alert, Button, Card, Input, InputNumber, Segmented, Select, Switch } from 'antd'
import axios from 'axios'
import { useState } from 'react'
import { useT } from '../../../lib/i18n'

const Field = ({ label, error, hint, children }) => (
  <label className='mb-4 block'>
    <span className='mb-1 block text-sm font-medium'>{label}</span>
    {children}
    {hint && <span className='mt-1 block text-xs text-ink-muted'>{hint}</span>}
    {error && <span className='mt-1 block text-xs text-danger-text'>{error}</span>}
  </label>
)

/** Writing a page in Markdown, with a preview made by the server (step 6.1). */
export default function PageEdit({ page, groups = [] }) {
  const { t } = useT()
  const isNew = !page
  const { data, setData, post, put, processing, errors, isDirty } = useForm({
    slug: page?.slug ?? '', title: page?.title ?? '', title_bn: page?.title_bn ?? '', body: page?.body ?? '', body_bn: page?.body_bn ?? '',
    is_published: page?.is_published ?? false, footer_group: page?.footer_group ?? null, sort_order: page?.sort_order ?? 0,
  })
  const [lang, setLang] = useState('en')
  const [preview, setPreview] = useState(null)
  const bodyKey = lang === 'en' ? 'body' : 'body_bn'
  const showPreview = async () => {
    const { data: res } = await axios.post('/admin/pages/preview', { body: data[bodyKey] })
    setPreview(res.html)
  }
  const save = (e) => { e.preventDefault(); isNew ? post('/admin/pages') : put(`/admin/pages/${page.id}`, { preserveScroll: true }) }

  return (
    <div className='max-w-4xl'>
      <Head title={isNew ? t('New page') : page.title} />
      <Link href='/admin/pages' className='text-sm text-ink-muted hover:underline'>← {t('Site pages')}</Link>
      <h1 className='mb-4 mt-1 text-2xl font-semibold'>{isNew ? t('New page') : page.title}</h1>
      {page?.is_agreement && <Alert className='mb-4' type='warning' showIcon message={t('This is the Artist Agreement. Saving a change asks every artist to read and accept it again before they can keep selling.')} />}

      <form onSubmit={save}>
        <Card size='small' className='mb-4'>
          {isNew && (
            <Field label={t('Address')} hint={t('Small letters, numbers and dashes, e.g. gift-cards. The page will be at /p/…')} error={errors.slug}>
              <Input addonBefore='/p/' value={data.slug} onChange={(e) => setData('slug', e.target.value.toLowerCase())} maxLength={60} />
            </Field>
          )}
          <div className='grid gap-x-4 sm:grid-cols-2'>
            <Field label={t('Title (English)')} error={errors.title}><Input value={data.title} onChange={(e) => setData('title', e.target.value)} maxLength={120} /></Field>
            <Field label={t('Title (Bangla)')} error={errors.title_bn}><Input value={data.title_bn} onChange={(e) => setData('title_bn', e.target.value)} maxLength={120} /></Field>
            <Field label={t('Footer')} error={errors.footer_group}>
              <Select className='w-full' value={data.footer_group} onChange={(v) => setData('footer_group', v ?? null)} allowClear placeholder={t('Not in the footer')}
                options={groups.map((g) => ({ value: g, label: t(g === 'help' ? 'Help' : 'Legal') }))} />
            </Field>
            <Field label={t('Order in the footer')} error={errors.sort_order}><InputNumber min={0} max={99} value={data.sort_order} onChange={(v) => setData('sort_order', v ?? 0)} /></Field>
          </div>
          {!page?.is_agreement && (
            <label className='flex items-center gap-2 text-sm'><Switch checked={data.is_published} onChange={(v) => setData('is_published', v)} /> {t('Published (anyone can read it)')}</label>
          )}
        </Card>

        <Card size='small' className='mb-4'>
          <div className='mb-3 flex flex-wrap items-center justify-between gap-2'>
            <Segmented value={lang} onChange={(v) => { setLang(v); setPreview(null) }} options={[{ value: 'en', label: t('English') }, { value: 'bn', label: t('Bangla') }]} />
            <Button onClick={showPreview}>{t('Preview')}</Button>
          </div>
          <Field label={lang === 'en' ? t('Text (English)') : t('Text (Bangla, optional)')} error={errors[bodyKey]}
            hint={t('Markdown: ## for a heading, - for a list, **bold**, [link](/shop). HTML is not allowed. {site}, {return_days}, {escrow_days} and {cod_max} are filled in from the settings.')}>
            <Input.TextArea value={data[bodyKey]} onChange={(e) => setData(bodyKey, e.target.value)} autoSize={{ minRows: 14, maxRows: 40 }} className='font-mono text-sm' />
          </Field>
          {preview !== null && <div className='legal rounded border border-paper-300 p-4' dangerouslySetInnerHTML={{ __html: preview }} />}
        </Card>

        <div className='flex flex-wrap items-center gap-3'>
          <Button type='primary' htmlType='submit' loading={processing} disabled={!isNew && !isDirty}>{t('Save page')}</Button>
          {page?.url && page.is_published && <a href={page.url} target='_blank' rel='noreferrer' className='text-sm underline'>{t('Open the page')}</a>}
        </div>
      </form>
    </div>
  )
}
