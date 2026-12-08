import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { Alert, Button, Card, Col, Descriptions, Image, Input, InputNumber, Modal, Popconfirm, Radio, Row, Tag } from 'antd'
import { useState } from 'react'
import { useT } from '../../../lib/i18n'
import { ARTIST_STATUS, FEE_STATUS } from './Index'

const PAYOUT_TYPES = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', bank: 'Bank account' }
const CHECK_STATUS = { pending: ['Not checked yet', 'blue'], verified: ['Checked', 'green'], rejected: ['Not accepted', 'red'] }

/** Waive, lower, or collect later. Used when approving and when changing the fee afterwards. */
function FeeChoice({ form, fee }) {
  const { t, taka } = useT()
  const { data, setData, errors } = form
  return (
    <div className='space-y-3'>
      <div className='text-sm text-ink-muted'>
        {t('Fee :fee', { fee: taka(fee.fee) })}
        {fee.coupon && ` · ${t('coupon :code', { code: fee.coupon })}`}
        {' · '}{t('at most :amount can be asked', { amount: taka(fee.max_due) })}
      </div>
      <Radio.Group value={data.fee} onChange={(e) => setData('fee', e.target.value)} className='flex flex-col gap-2'>
        <Radio value='waive'>{t('Waive it (nothing to pay)')}</Radio>
        <Radio value='discount' disabled={fee.max_due <= 1}>{t('Lower it')}</Radio>
        <Radio value='later' disabled={fee.max_due <= 0}>{t('Collect :amount later', { amount: taka(fee.max_due) })}</Radio>
      </Radio.Group>
      {data.fee === 'discount' && (
        <label className='block'>
          <span className='mb-1 block text-sm text-ink-muted'>{t('Amount to collect (৳)')}</span>
          <InputNumber className='w-full' min={1} max={fee.max_due - 1} value={data.amount_due}
            onChange={(value) => setData('amount_due', value)} status={errors.amount_due && 'error'} />
          {errors.amount_due && <span className='mt-1 block text-sm text-danger-text'>{errors.amount_due}</span>}
        </label>
      )}
      <label className='block'>
        <span className='mb-1 block text-sm text-ink-muted'>{t('Note about the fee (optional, only staff see it)')}</span>
        <Input.TextArea rows={2} maxLength={500} value={data.fee_note} onChange={(e) => setData('fee_note', e.target.value)} />
      </label>
      {errors.fee && <span className='block text-sm text-danger-text'>{errors.fee}</span>}
    </div>
  )
}

function CommissionInput({ form, commission }) {
  const { t, n } = useT()
  const { data, setData, errors } = form
  return (
    <label className='block'>
      <span className='mb-1 block text-sm text-ink-muted'>{t('Commission for this artist (%)')}</span>
      <InputNumber className='w-full' min={commission.minimum} max={50} step={0.5} value={data.commission_rate}
        placeholder={t('Default: :rate%', { rate: n(commission.default) })}
        onChange={(value) => setData('commission_rate', value)} status={errors.commission_rate && 'error'} />
      {errors.commission_rate
        ? <span className='mt-1 block text-sm text-danger-text'>{errors.commission_rate}</span>
        : <span className='mt-1 block text-xs text-ink-muted'>{t('Empty: the default rate. Never below :min%.', { min: n(commission.minimum) })}</span>}
    </label>
  )
}

function ReasonModal({ open, title, okText, url, onClose, hint }) {
  const { t } = useT()
  const form = useForm({ reason: '' })
  const submit = () => form.post(url, { preserveScroll: true, onSuccess: () => { form.reset(); onClose() } })
  return (
    <Modal open={open} title={title} okText={okText} okButtonProps={{ danger: true, loading: form.processing }}
      cancelText={t('Cancel')} onOk={submit} onCancel={onClose} destroyOnClose>
      <p className='mb-3 text-ink-muted'>{hint}</p>
      <Input.TextArea rows={5} maxLength={2000} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)}
        status={form.errors.reason && 'error'} placeholder={t('Write clearly what is wrong, the artist will read this.')} />
      {form.errors.reason && <span className='mt-1 block text-sm text-danger-text'>{form.errors.reason}</span>}
    </Modal>
  )
}

function Duplicates({ rows, what }) {
  const { t } = useT()
  if (!rows?.length) return null
  return (
    <Alert type='warning' showIcon className='mb-3' message={t('The same :what is used by another artist:', { what: t(what) })}
      description={rows.map((row) => <Link key={row.id} href={`/admin/artists/${row.id}`} className='mr-3 underline'>{row.name ?? `#${row.id}`}</Link>)} />
  )
}

export default function ArtistShow({ artist, user, payout, identity, agreement, fee, commission, history }) {
  const { t, n, taka, date } = useT()
  const { flash, errors: pageErrors } = usePage().props
  const [modal, setModal] = useState(null)
  const base = `/admin/artists/${artist.id}`

  const approveForm = useForm({ commission_rate: artist.commission_rate, fee: 'later', amount_due: null, fee_note: '' })
  const feeForm = useForm({ fee: fee?.status === 'waived' ? 'waive' : 'later', amount_due: null, fee_note: fee?.note ?? '' })
  const commissionForm = useForm({ commission_rate: artist.commission_rate })

  const approve = () => approveForm.post(`${base}/approve`, { preserveScroll: true, onSuccess: () => setModal(null) })
  const when = (iso) => iso ? date(iso) : '—'
  const status = ARTIST_STATUS[artist.status] ?? [artist.status]

  return (
    <div>
      <Head title={artist.name} />
      <Link href='/admin/artists' className='text-sm text-ink-muted hover:text-ink'>← {t('All artists')}</Link>

      <div className='mb-5 mt-3 flex flex-wrap items-center gap-4'>
        {artist.photo && <img src={artist.photo} alt='' className='h-16 w-16 rounded-full object-cover' />}
        <div className='min-w-0'>
          <h1 className='text-3xl font-semibold'>{artist.name}</h1>
          <div className='mt-1 flex flex-wrap items-center gap-2 text-ink-muted'>
            <Tag color={status[1]}>{t(status[0])}</Tag>
            <span>{artist.place}</span>
            {artist.submitted_at && <span>{t('Sent on :date', { date: date(artist.submitted_at) })}</span>}
          </div>
        </div>
      </div>

      {flash?.success && <Alert type='success' showIcon className='mb-4' message={flash.success} />}
      {pageErrors?.status && <Alert type='error' showIcon className='mb-4' message={pageErrors.status} />}

      {/* Decision */}
      <Card className='mb-6'>
        {artist.status === 'pending_review' && (
          <div className='flex flex-wrap items-center justify-between gap-3'>
            <p className='text-ink-muted'>{t('Check everything below, then decide.')}</p>
            <div className='flex flex-wrap gap-2'>
              <Button danger onClick={() => setModal('reject')}>{t('Send back')}</Button>
              <Button type='primary' onClick={() => setModal('approve')}>{t('Approve')}</Button>
            </div>
          </div>
        )}
        {artist.status === 'approved' && (
          <div className='flex flex-wrap items-center justify-between gap-3'>
            <p className='text-ink-muted'>
              {t('Approved on :date by :name.', { date: when(artist.reviewed_at), name: artist.reviewer ?? '—' })}
            </p>
            <Button danger onClick={() => setModal('suspend')}>{t('Suspend')}</Button>
          </div>
        )}
        {artist.status === 'suspended' && (
          <div className='space-y-3'>
            <Alert type='error' message={t('Suspended')} description={artist.suspension_reason} />
            <Popconfirm title={t('Make this artist active again?')} okText={t('Yes')} cancelText={t('No')}
              onConfirm={() => router.post(`${base}/reinstate`, {}, { preserveScroll: true })}>
              <Button type='primary'>{t('Make active again')}</Button>
            </Popconfirm>
          </div>
        )}
        {artist.status === 'rejected' && (
          <Alert type='warning' message={t('Sent back. Waiting for the artist to send it again.')} description={artist.rejection_reason} />
        )}
        {artist.status === 'draft' && <p className='text-ink-muted'>{t('The artist has not sent the application yet.')}</p>}
      </Card>

      <Row gutter={[24, 24]}>
        <Col xs={24} lg={14}>
          <Card title={t('Profile')} className='mb-6'>
            <p className='whitespace-pre-line'>{artist.bio}</p>
            {artist.story && <p className='mt-3 whitespace-pre-line text-ink-muted'>{artist.story}</p>}
            <div className='mt-4 flex flex-wrap gap-3 text-sm'>
              {artist.website && <a href={artist.website} target='_blank' rel='noopener noreferrer nofollow' className='underline'>{t('Website')}</a>}
              {Object.entries(artist.social_links).map(([network, url]) => (
                <a key={network} href={url} target='_blank' rel='noopener noreferrer nofollow' className='capitalize underline'>{network}</a>
              ))}
            </div>
          </Card>

          <Card title={t('Work samples')} className='mb-6'>
            <Image.PreviewGroup>
              <div className='grid grid-cols-2 gap-3 sm:grid-cols-3'>
                {artist.portfolio.map((item) => item.thumb ? (
                  <Image key={item.id} src={item.thumb} preview={{ src: item.medium ?? item.thumb }} alt=''
                    className='aspect-square w-full rounded object-cover' />
                ) : (
                  <div key={item.id} className='flex aspect-square items-center justify-center rounded bg-paper-200 text-xs text-ink-muted'>
                    {t('Image is being prepared…')}
                  </div>
                ))}
              </div>
            </Image.PreviewGroup>
          </Card>

          <Card title={t('Identity (NID)')} className='mb-6'>
            {identity ? (
              <>
                <Duplicates rows={identity.also_used_by} what='NID number' />
                <Descriptions column={1} size='small' className='mb-4'>
                  <Descriptions.Item label={t('Name as on the NID')}>{identity.name_on_nid}</Descriptions.Item>
                  <Descriptions.Item label={t('Account name')}>{user.name}</Descriptions.Item>
                  <Descriptions.Item label={t('NID number')}>{identity.masked_number} <span className='text-xs text-ink-muted'>({t('full number on the card photo')})</span></Descriptions.Item>
                  <Descriptions.Item label={t('Date of birth')}>{identity.date_of_birth ? date(identity.date_of_birth) : '—'}</Descriptions.Item>
                  <Descriptions.Item label={t('Check')}><Tag color={CHECK_STATUS[identity.status]?.[1]}>{t(CHECK_STATUS[identity.status]?.[0] ?? identity.status)}</Tag></Descriptions.Item>
                </Descriptions>
                <p className='mb-2 text-xs text-ink-muted'>{t('Opening these photos is written to the security log.')}</p>
                <Image.PreviewGroup>
                  <div className='grid gap-3 sm:grid-cols-2'>
                    {['front', 'back'].map((side) => identity[side] && (
                      <Image key={side} src={`${base}/identity/${side}`} alt={t(side === 'front' ? 'Front side' : 'Back side')} className='w-full rounded' />
                    ))}
                  </div>
                </Image.PreviewGroup>
              </>
            ) : <p className='text-ink-muted'>{t('Not given yet.')}</p>}
          </Card>
        </Col>

        <Col xs={24} lg={10}>
          <Card title={t('Account')} className='mb-6'>
            <Descriptions column={1} size='small'>
              <Descriptions.Item label={t('Name')}>{user.name}</Descriptions.Item>
              <Descriptions.Item label={t('Email')}>{user.email} {user.email_verified && <Tag color='green' className='ml-1'>{t('Confirmed')}</Tag>}</Descriptions.Item>
              <Descriptions.Item label={t('Mobile number')}>{user.phone ?? '—'}</Descriptions.Item>
              <Descriptions.Item label={t('Joined')}>{when(user.joined_at)}</Descriptions.Item>
            </Descriptions>
          </Card>

          <Card title={t('Payment details')} className='mb-6'>
            {payout ? (
              <>
                <Duplicates rows={payout.also_used_by} what='payout account' />
                <Descriptions column={1} size='small'>
                  <Descriptions.Item label={t('Type')}>{t(PAYOUT_TYPES[payout.type] ?? payout.type)}</Descriptions.Item>
                  <Descriptions.Item label={t('Account holder name')}>{payout.account_name}</Descriptions.Item>
                  <Descriptions.Item label={t('Number')}>{payout.masked_number}</Descriptions.Item>
                  {payout.type === 'bank' && <>
                    <Descriptions.Item label={t('Bank name')}>{payout.bank_name}</Descriptions.Item>
                    <Descriptions.Item label={t('Branch')}>{payout.branch_name}</Descriptions.Item>
                    <Descriptions.Item label={t('Routing number')}>{payout.routing_number}</Descriptions.Item>
                  </>}
                  <Descriptions.Item label={t('Check')}>
                    {payout.verified_at ? <Tag color='green'>{t('Checked')}</Tag> : <Tag color='blue'>{t('Not checked yet')}</Tag>}
                  </Descriptions.Item>
                </Descriptions>
                {payout.account_name.trim().toLowerCase() !== (identity?.name_on_nid ?? '').trim().toLowerCase() && identity && (
                  <Alert type='info' showIcon className='mt-3' message={t('The account holder name is not the same as the name on the NID.')} />
                )}
              </>
            ) : <p className='text-ink-muted'>{t('Not given yet.')}</p>}
          </Card>

          <Card title={t('Registration fee')} className='mb-6'>
            {fee ? (
              <>
                <Descriptions column={1} size='small'>
                  <Descriptions.Item label={t('Fee')}>{taka(fee.fee)}</Descriptions.Item>
                  <Descriptions.Item label={t('Discount')}>{taka(fee.discount)}{fee.coupon && <Tag className='ml-2 font-mono'>{fee.coupon}</Tag>}</Descriptions.Item>
                  <Descriptions.Item label={t('Amount due')}>{taka(fee.amount_due)}</Descriptions.Item>
                  <Descriptions.Item label={t('Status')}>{t(FEE_STATUS[fee.status] ?? fee.status)}</Descriptions.Item>
                  {fee.note && <Descriptions.Item label={t('Note')}>{fee.note}</Descriptions.Item>}
                </Descriptions>
                {artist.status === 'approved' && fee.locked && fee.status !== 'paid' && (
                  <div className='mt-4 border-t border-paper-300 pt-4'>
                    <FeeChoice form={feeForm} fee={fee} />
                    <Button className='mt-3' loading={feeForm.processing}
                      onClick={() => feeForm.put(`${base}/fee`, { preserveScroll: true })}>{t('Save fee')}</Button>
                  </div>
                )}
              </>
            ) : <p className='text-ink-muted'>{t('Not worked out yet.')}</p>}
          </Card>

          {artist.status === 'approved' && (
            <Card title={t('Commission')} className='mb-6'>
              <CommissionInput form={commissionForm} commission={commission} />
              <Button className='mt-3' loading={commissionForm.processing}
                onClick={() => commissionForm.put(`${base}/commission`, { preserveScroll: true })}>{t('Save commission')}</Button>
            </Card>
          )}

          <Card title={t('Artist Agreement')} className='mb-6'>
            {agreement ? (
              <Descriptions column={1} size='small'>
                <Descriptions.Item label={t('Signed as')}>{agreement.signed_name}</Descriptions.Item>
                <Descriptions.Item label={t('When')}>{when(agreement.accepted_at)}</Descriptions.Item>
                <Descriptions.Item label={t('IP address')}>{agreement.ip ?? '—'}</Descriptions.Item>
                <Descriptions.Item label={t('Version')}>
                  {agreement.is_current ? <Tag color='green'>{t('Current text')}</Tag> : <Tag color='orange'>{t('An older text')}</Tag>}
                </Descriptions.Item>
              </Descriptions>
            ) : <p className='text-ink-muted'>{t('Not accepted yet.')}</p>}
          </Card>

          {history.length > 0 && (
            <Card title={t('History')}>
              <ul className='space-y-2 text-sm'>
                {history.map((item) => (
                  <li key={item.id} className='flex flex-wrap justify-between gap-2'>
                    <span>{item.status ? <Tag color={ARTIST_STATUS[item.status]?.[1]}>{t(ARTIST_STATUS[item.status]?.[0] ?? item.status)}</Tag> : t('Updated')}{item.by && <span className='text-ink-muted'>{item.by}</span>}</span>
                    <span className='text-ink-muted'>{date(item.at)}</span>
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </Col>
      </Row>

      <Modal open={modal === 'approve'} title={t('Approve :name', { name: artist.name })} okText={t('Approve')} cancelText={t('Cancel')}
        okButtonProps={{ loading: approveForm.processing }} onOk={approve} onCancel={() => setModal(null)} destroyOnClose>
        <div className='space-y-5'>
          <CommissionInput form={approveForm} commission={commission} />
          {fee?.locked && <FeeChoice form={approveForm} fee={fee} />}
          <p className='text-sm text-ink-muted'>{t('The artist gets an email, and their NID and payment details are marked as checked.')}</p>
        </div>
      </Modal>
      <ReasonModal open={modal === 'reject'} url={`${base}/reject`} onClose={() => setModal(null)}
        title={t('Send the application back')} okText={t('Send back')}
        hint={t('The artist can fix it and send it again. They get an email with your reason.')} />
      <ReasonModal open={modal === 'suspend'} url={`${base}/suspend`} onClose={() => setModal(null)}
        title={t('Suspend :name', { name: artist.name })} okText={t('Suspend')}
        hint={t('The artist loses artist rights until you make them active again. They get an email with your reason.')} />
    </div>
  )
}
