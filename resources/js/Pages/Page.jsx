import { Head } from '@inertiajs/react'
import ContactForm from '../components/ContactForm'
import Container from '../components/ui/Container'
import { useT } from '../lib/i18n'

/** A page of the site (step 6.1): Terms, Privacy, Returns, Delivery, Contact (with its form). */
export default function Page({ page }) {
  const { t, date } = useT()
  return (
    <Container className='max-w-3xl py-10 md:py-14'>
      <Head title={page.title} />
      <h1 className='text-3xl font-semibold md:text-4xl'>{page.title}</h1>
      {page.updated_at && <p className='mt-2 text-sm text-ink-muted'>{t('Last updated :date', { date: date(page.updated_at) })}</p>}
      {/* Server-made HTML from the team's Markdown, with raw HTML and unsafe links removed. */}
      <div className='legal mt-8' dangerouslySetInnerHTML={{ __html: page.html }} />
      {page.slug === 'contact' && <ContactForm />}
    </Container>
  )
}
