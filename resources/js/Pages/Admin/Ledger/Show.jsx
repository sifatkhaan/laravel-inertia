import { Head, Link, useForm } from '@inertiajs/react'
import { Button, Card, Input, InputNumber, Statistic } from 'antd'
import { ArrowLeftOutlined } from '@ant-design/icons'
import LedgerRows from '../../../components/LedgerRows'
import InputError from '../../../components/InputError'
import { useT } from '../../../lib/i18n'

/** One artist's ledger, and a correction line when something needs putting right. */
export default function LedgerShow({ artist, summary, maxAdjustment, rows }) {
  const { t, taka, n } = useT()
  const form = useForm({ amount: null, reason: '' })
  const submit = (e) => {
    e.preventDefault()
    form.post(`/admin/ledger/${artist.id}/adjust`, { preserveScroll: true, onSuccess: () => form.reset() })
  }
  return (
    <div className='max-w-4xl'>
      <Head title={artist.name} />
      <Link href='/admin/ledger' className='inline-flex items-center gap-1 text-sm text-ink-muted'><ArrowLeftOutlined /> {t('Artist ledger')}</Link>
      <h1 className='mb-1 mt-1 text-2xl font-semibold'>{artist.name}</h1>
      <p className='mb-4 text-sm text-ink-muted'>{t('Commission rate now: :rate% (each sale keeps the rate it was sold at).', { rate: n(artist.rate) })}</p>
      <div className='mb-5 grid grid-cols-2 gap-3 md:grid-cols-4'>
        <Card size='small'><Statistic title={t('Can be withdrawn')} value={taka(summary.available)} /></Card>
        <Card size='small'><Statistic title={t('Held for now')} value={taka(summary.held)} /></Card>
        <Card size='small'><Statistic title={t('Total sales')} value={taka(summary.sales)} /></Card>
        <Card size='small'><Statistic title={t('Commission')} value={taka(summary.commission)} /></Card>
      </div>
      <Card size='small' className='mb-5' title={t('Add a correction')}>
        <form onSubmit={submit} className='space-y-2'>
          <p className='text-xs text-ink-muted'>{t('Use + to add money and − to take it off. It can be withdrawn at once. Your name and the reason are kept with it, and you may be asked for your password.')}</p>
          <div className='flex flex-wrap gap-2'>
            <InputNumber className='w-44' placeholder={t('Amount (৳)')} min={-maxAdjustment} max={maxAdjustment} step={1} precision={2}
              value={form.data.amount} onChange={(v) => form.setData('amount', v)} aria-label={t('Amount (৳)')} />
            <Input className='min-w-[12rem] flex-1' maxLength={255} placeholder={t('Reason, e.g. courier damage paid by us')}
              value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} aria-label={t('Reason')} />
            <Button type='primary' htmlType='submit' loading={form.processing}>{t('Add')}</Button>
          </div>
          <InputError message={form.errors.amount || form.errors.reason} />
        </form>
      </Card>
      <LedgerRows rows={rows} team />
    </div>
  )
}
