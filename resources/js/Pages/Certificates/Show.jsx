import { Head, Link } from '@inertiajs/react';
import { QRCode } from 'antd';
import { FiAlertTriangle, FiArrowLeft, FiCheckCircle, FiDownload, FiPrinter } from 'react-icons/fi';
import Button from '../../components/ui/Button';
import Container from '../../components/ui/Container';
import { useT } from '../../lib/i18n';

const KIND = { painting: 'Painting', sketch: 'Sketch', sculpture: 'Sculpture', photography: 'Photography', digital: 'Digital art', craft: 'Craft' };

/**
 * A Certificate of Authenticity (step 5.2). Checked by anyone with the code (no owner shown), or the buyer's own
 * copy to print or save as PDF (with their name). Printing shows only the certificate.
 */
export default function Show({ certificate: c, owner, printable, back }) {
    const { t, date } = useT();
    const Row = ({ label, value }) => value ? (
        <div className='flex justify-between gap-4 border-b border-paper-200 py-1.5 text-sm'><dt className='text-ink-muted'>{label}</dt><dd className='text-right font-medium'>{value}</dd></div>
    ) : null;

    return (
        <Container className='max-w-3xl py-8'>
            <Head title={t('Certificate of Authenticity')} />
            <style>{`@media print {
                body * { visibility: hidden !important; }
                #certificate, #certificate * { visibility: visible !important; }
                #certificate { position: absolute; inset: 0; margin: 0; border: none; box-shadow: none; }
            }`}</style>
            {printable && (
                <div className='mb-4 flex flex-wrap items-center justify-between gap-2'>
                    <Link href={back} className='inline-flex items-center gap-1 text-sm underline'><FiArrowLeft aria-hidden /> {t('Back to the order')}</Link>
                    <span className='flex gap-2'>
                        {/* A real file download, not an Inertia visit. */}
                        <a href={`${typeof window !== 'undefined' ? window.location.pathname : ''}.pdf`} className='inline-flex items-center rounded border border-paper-400 px-3 py-1.5 text-sm hover:bg-paper-200'><FiDownload aria-hidden className='mr-1 inline' /> {t('Download PDF')}</a>
                        <Button size='sm' onClick={() => window.print()}><FiPrinter aria-hidden className='mr-1 inline' /> {t('Print')}</Button>
                    </span>
                </div>
            )}
            {!printable && (
                <div className={`mb-4 flex items-start gap-2 rounded-md p-4 ${c.valid ? 'bg-sage-50 text-sage-800' : 'bg-danger-bg text-danger-text'}`} role='status'>
                    {c.valid ? <FiCheckCircle aria-hidden className='mt-0.5 shrink-0' /> : <FiAlertTriangle aria-hidden className='mt-0.5 shrink-0' />}
                    <p className='text-sm font-medium'>{c.valid
                        ? t('This is a real certificate from Borno Bilash. The artwork below was sold here as an original.')
                        : t('This certificate is no longer valid: the artwork was returned or the money refunded.')}</p>
                </div>
            )}
            <article id='certificate' className='rounded-lg border-4 border-double border-sage-600 bg-white p-6 shadow-sm md:p-10'>
                <p className='text-center text-sm font-semibold text-sage-700'>{t('Borno Bilash')}</p>
                <h1 className='mt-2 text-center text-2xl font-semibold md:text-3xl'>{t('Certificate of Authenticity')}</h1>
                <p className='mt-2 text-center text-sm text-ink-muted'>{t('This certifies that the artwork described here is an original work by the artist named below, sold through Borno Bilash.')}</p>
                <div className='mt-6 grid gap-6 md:grid-cols-[1fr_1.2fr]'>
                    {c.image_url && <img src={c.image_url} alt={c.title} className='mx-auto max-h-72 w-full rounded object-contain' />}
                    <dl>
                        <Row label={t('Artwork')} value={c.title} />
                        {c.edition && <Row label={t('Edition')} value={c.edition} />}
                        <Row label={t('Artist')} value={c.artist} />
                        <Row label={t('Year')} value={c.year} />
                        <Row label={t('Type')} value={c.kind ? t(KIND[c.kind] ?? c.kind) : null} />
                        {!c.edition && <Row label={t('Size')} value={c.size} />}
                        {owner && <Row label={t('Owner')} value={owner} />}
                        <Row label={t('Issued')} value={date(c.issued_at)} />
                        <Row label={t('Certificate number')} value={<span className='font-mono'>{c.code}</span>} />
                    </dl>
                </div>
                <div className='mt-6 flex flex-col items-center gap-2 border-t border-paper-200 pt-6 sm:flex-row sm:justify-between'>
                    <p className='max-w-sm text-xs text-ink-muted'>{t('Scan the code, or type the number at :site/certificates, to check this certificate.', { site: window.location.host })}</p>
                    <QRCode value={c.url} type='svg' size={112} bordered={false} />
                </div>
                <p className='mt-4 text-center text-xs text-ink-muted'>{t('The copyright stays with the artist. Owning the artwork does not give the right to copy or print it.')}</p>
            </article>
            {!printable && c.artwork_url && <p className='mt-4 text-sm'><Link href={c.artwork_url} className='underline'>{t('See the artwork')}</Link></p>}
        </Container>
    );
}
