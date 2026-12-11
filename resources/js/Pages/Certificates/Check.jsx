import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Button from '../../components/ui/Button';
import Container from '../../components/ui/Container';
import { inputClass } from '../../components/FormField';
import { useT } from '../../lib/i18n';

/** Type a certificate number to check it (step 5.2). */
export default function Check({ typed, notFound }) {
    const { t } = useT();
    const [code, setCode] = useState(typed ?? '');
    return (
        <Container className='max-w-xl py-12'>
            <Head title={t('Check a certificate')} />
            <h1 className='text-2xl font-semibold md:text-3xl'>{t('Check a certificate')}</h1>
            <p className='mt-2 text-ink-muted'>{t('Every original sold on Borno Bilash comes with a Certificate of Authenticity. Type its number to see if it is real.')}</p>
            <form className='mt-6' onSubmit={(e) => { e.preventDefault(); router.get('/certificates', { code }); }}>
                <label htmlFor='code' className='block text-sm font-medium'>{t('Certificate number')}</label>
                <input id='code' className={`${inputClass} font-mono uppercase`} value={code} onChange={(e) => setCode(e.target.value)} maxLength={30}
                    placeholder='BB-XXXX-XXXX-XXXX' required autoComplete='off' spellCheck={false} />
                {notFound && <p className='mt-2 text-sm text-danger-text' role='alert'>{t('No certificate has this number. Check it and try again.')}</p>}
                <Button type='submit' className='mt-4'>{t('Check')}</Button>
            </form>
        </Container>
    );
}
