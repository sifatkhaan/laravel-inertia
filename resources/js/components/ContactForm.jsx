import { useForm, usePage } from '@inertiajs/react'
import FormField, { inputClass } from './FormField'
import InputError from './InputError'
import InputLabel from './InputLabel'
import SubmitButton from './SubmitButton'
import Alert from './ui/Alert'
import Card from './ui/Card'
import { useT } from '../lib/i18n'

export const TOPICS = { order: 'An order', payment: 'A payment or refund', selling: 'Selling on Borno Bilash', artwork: 'An artwork', other: 'Something else' }

/** The Contact page's form. Signed-in visitors don't type their name or email again. */
export default function ContactForm() {
  const { t } = useT()
  const { auth, flash } = usePage().props
  const user = auth?.user
  const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '', phone: '', topic: 'order', message: '', website: '' })
  const submit = (e) => {
    e.preventDefault()
    post('/contact', { preserveScroll: true, onSuccess: () => reset('message', 'phone') })
  }
  return (
    <Card className='mt-10'>
      <h2 className='mb-4 text-xl font-semibold'>{t('Write to us')}</h2>
      <Alert tone="success" className='mb-4'>{flash?.success}</Alert>
      <form onSubmit={submit}>
        {user ? (
          <p className='mb-4 text-sm text-ink-muted'>{t('We will reply to :email.', { email: user.email })}</p>
        ) : (
          <div className='grid gap-x-4 sm:grid-cols-2'>
            <FormField id="name" label={t('Your name')} required maxLength={80} value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} />
            <FormField id="email" type="email" label={t('Email')} required maxLength={150} value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} />
          </div>
        )}
        <div className='grid gap-x-4 sm:grid-cols-2'>
          <FormField id="phone" type="tel" label={t('Mobile (optional)')} inputMode="tel" maxLength={14} value={data.phone} onChange={(e) => setData('phone', e.target.value)} error={errors.phone} />
          <div className='mb-4'>
            <InputLabel htmlFor="topic" value={t('About')} />
            <select id="topic" value={data.topic} onChange={(e) => setData('topic', e.target.value)} className={inputClass}>
              {Object.entries(TOPICS).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
            </select>
          </div>
        </div>
        <div className='mb-4'>
          <InputLabel htmlFor="message" value={t('Message')} />
          <textarea id="message" rows={6} required minLength={10} maxLength={3000} value={data.message} onChange={(e) => setData('message', e.target.value)} className={inputClass} />
          <InputError message={errors.message} className='mt-1' />
        </div>
        {/* Hidden from people; only bots fill it in. */}
        <div aria-hidden="true" className='absolute -left-[9999px] h-0 w-0 overflow-hidden'>
          <label htmlFor="website">Website</label>
          <input id="website" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
        </div>
        <SubmitButton processing={processing} block={false}>{t('Send message')}</SubmitButton>
      </form>
    </Card>
  )
}
