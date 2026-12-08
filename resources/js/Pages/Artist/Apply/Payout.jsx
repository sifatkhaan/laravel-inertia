import { useForm } from '@inertiajs/react';
import { FiLock } from 'react-icons/fi';
import { ApplicationShell } from '../../../components/ArtistApplication';
import FormField from '../../../components/FormField';
import InputError from '../../../components/InputError';
import Alert from '../../../components/ui/Alert';
import Button from '../../../components/ui/Button';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

const TYPE_LABELS = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', bank: 'Bank account' };

export default function Payout({ steps, profile, types }) {
    const { t } = useT();
    const saved = profile.payout;
    const { data, setData, post, processing, errors } = useForm({
        type: saved?.type ?? 'bkash',
        account_name: saved?.account_name ?? '',
        account_number: '', // never filled in from the server
        bank_name: saved?.bank_name ?? '',
        branch_name: saved?.branch_name ?? '',
        routing_number: saved?.routing_number ?? '',
    });
    const isBank = data.type === 'bank';
    const canKeepNumber = saved && saved.type === data.type;

    const submit = (e) => {
        e.preventDefault();
        post('/artist/apply/payout', { preserveScroll: 'errors' });
    };

    return (
        <ApplicationShell steps={steps} current="payout" title={t('Payment details')}
            subtitle={t('Where we send the money from your sales.')}>
            <Alert tone="info" className="mb-6 flex gap-3">
                <FiLock aria-hidden className="mt-0.5 shrink-0" />
                <span>{t('The account number is stored encrypted. Only the last 4 digits are ever shown, and you get an email whenever these details change.')}</span>
            </Alert>

            <form onSubmit={submit} noValidate>
                <Card className="mb-6">
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium text-ink">{t('How do you want to be paid?')}</legend>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {types.map((type) => (
                                <label key={type} className={`flex cursor-pointer items-center justify-center rounded border px-3 py-3 text-sm font-medium transition ${
                                    data.type === type ? 'border-sage-600 bg-sage-50 text-sage-800 ring-2 ring-sage-200' : 'border-paper-400 hover:border-sage-400'}`}>
                                    <input type="radio" name="type" value={type} className="sr-only"
                                        checked={data.type === type} onChange={() => setData('type', type)} />
                                    {t(TYPE_LABELS[type])}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.type} className="mt-1" />
                    </fieldset>
                </Card>

                <Card className="mb-6">
                    <FormField id="account_name" label={t('Account holder name')} required autoComplete="name"
                        hint={isBank ? t('Exactly as written in your bank account.') : t('The name the account is registered in.')}
                        value={data.account_name} onChange={(e) => setData('account_name', e.target.value)} error={errors.account_name} />

                    <FormField id="account_number" label={isBank ? t('Account number') : t(':wallet number', { wallet: t(TYPE_LABELS[data.type]) })}
                        required={!canKeepNumber} inputMode="numeric" autoComplete="off" spellCheck={false}
                        placeholder={canKeepNumber ? t('Saved: :number', { number: saved.masked_number }) : (isBank ? '' : '01XXXXXXXXX')}
                        hint={canKeepNumber ? t('Leave empty to keep the saved number.') : (isBank ? t('Digits only.') : t('A personal account, not a merchant or agent number.'))}
                        value={data.account_number} onChange={(e) => setData('account_number', e.target.value)} error={errors.account_number} />

                    {isBank && (
                        <>
                            <FormField id="bank_name" label={t('Bank name')} required placeholder={t('e.g. Sonali Bank')}
                                value={data.bank_name} onChange={(e) => setData('bank_name', e.target.value)} error={errors.bank_name} />
                            <div className="grid gap-x-4 sm:grid-cols-2">
                                <FormField id="branch_name" label={t('Branch')} required
                                    value={data.branch_name} onChange={(e) => setData('branch_name', e.target.value)} error={errors.branch_name} />
                                <FormField id="routing_number" label={t('Routing number')} required inputMode="numeric" maxLength={9}
                                    hint={t('9 digits, printed on your cheque book.')}
                                    value={data.routing_number} onChange={(e) => setData('routing_number', e.target.value)} error={errors.routing_number} />
                            </div>
                        </>
                    )}
                </Card>

                <div className="flex flex-wrap justify-between gap-3">
                    <Button href="/artist/apply/samples" variant="ghost">{t('Back')}</Button>
                    <Button type="submit" loading={processing}>{t('Save and continue')}</Button>
                </div>
            </form>
        </ApplicationShell>
    );
}
