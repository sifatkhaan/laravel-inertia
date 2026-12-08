import { Head, useForm, usePage } from '@inertiajs/react'
import { FiCheckCircle } from 'react-icons/fi'
import FormField from '../../components/FormField'
import InputError from '../../components/InputError'
import Button from '../../components/ui/Button'
import { useT } from '../../lib/i18n'

/** The current Artist Agreement; an approved artist signs it again when the terms change. */
export default function Agreement({ agreement, accepted }) {
  const { t } = useT()
  const { auth } = usePage().props
  const { data, setData, post, processing, errors } = useForm({ accepted: false, signed_name: '' })

  const submit = (e) => {
    e.preventDefault()
    post('/artist/agreement', { preserveScroll: 'errors' })
  }

  return (
    <div className='mx-auto max-w-3xl'>
      <Head title={agreement.title} />
      <h1 className='text-2xl font-semibold sm:text-3xl'>{agreement.title}</h1>
      <p className='mt-1 text-ink-muted'>
        {accepted ? t('You have accepted the current version.') : t('The terms have changed. Please read them and accept to keep selling.')}
      </p>

      {/* Server-made HTML from our own Markdown, with raw HTML stripped. */}
      <div className='legal mt-5 max-h-[60vh] overflow-y-auto rounded-md border border-paper-300 p-4 pr-3 sm:p-5' tabIndex={0}
        aria-label={agreement.title} dangerouslySetInnerHTML={{ __html: agreement.html }} />

      {accepted ? (
        <p className='mt-6 flex items-center gap-2 font-medium text-success-text'><FiCheckCircle aria-hidden /> {t('Accepted')}</p>
      ) : (
        <form onSubmit={submit} noValidate className='mt-6 rounded-md border border-paper-300 p-4 sm:p-5'>
          <label className='flex items-start gap-3'>
            <input type='checkbox' className='mt-1 h-5 w-5 shrink-0 rounded border-paper-400 text-sage-700 focus:ring-sage-200'
              checked={data.accepted} onChange={(e) => setData('accepted', e.target.checked)}
              aria-invalid={errors.accepted ? true : undefined} />
            <span>{t('I have read the new Artist Agreement and accept it.')}</span>
          </label>
          <InputError message={errors.accepted} className='mt-2' />
          <FormField id='signed_name' className='mt-5' label={t('Type your full name as your signature')} required autoComplete='name'
            placeholder={auth?.user?.name} value={data.signed_name} onChange={(e) => setData('signed_name', e.target.value)}
            error={errors.signed_name} />
          <div className='mt-5 flex flex-wrap justify-between gap-3'>
            <Button href='/artist' variant='ghost'>{t('Back')}</Button>
            <Button type='submit' loading={processing}>{t('Accept the agreement')}</Button>
          </div>
        </form>
      )}
    </div>
  )
}
