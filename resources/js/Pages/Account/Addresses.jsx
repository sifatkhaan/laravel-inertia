import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FiEdit2, FiMapPin, FiPhone, FiPlus, FiStar, FiTrash2 } from 'react-icons/fi';
import FormField, { inputClass } from '../../components/FormField';
import InputError from '../../components/InputError';
import InputLabel from '../../components/InputLabel';
import SubmitButton from '../../components/SubmitButton';
import Alert from '../../components/ui/Alert';
import Button from '../../components/ui/Button';
import Card from '../../components/ui/Card';
import PageHeader from '../../components/ui/PageHeader';
import { useT } from '../../lib/i18n';

const EMPTY = {
    label: '', recipient_name: '', phone: '', division: '', district: '',
    upazila: '', area: '', address_line: '', postcode: '', is_default: false,
};

function AddressForm({ address, divisions, onDone }) {
    const { t } = useT();
    const { auth } = usePage().props;
    const returnTo = ['cart', 'checkout'].find((v) => v === new URLSearchParams(window.location.search).get('return')) ?? null;
    const form = useForm(address
        ? Object.fromEntries(Object.keys(EMPTY).map((key) => [key, address[key] ?? EMPTY[key]]))
        : { ...EMPTY, recipient_name: auth?.user?.name ?? '', phone: auth?.user?.phone ?? '' });
    const districts = divisions.find((d) => d.value === form.data.division)?.districts ?? [];

    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, return: returnTo }));
        const done = { preserveScroll: true, onSuccess: () => onDone() };
        address ? form.put(`/addresses/${address.id}`, done) : form.post('/addresses', done);
    };
    const field = (id, label, props = {}) => (
        <FormField id={id} label={label} value={form.data[id]} error={form.errors[id]}
            onChange={(e) => form.setData(id, e.target.value)} {...props} />
    );

    return (
        <Card as='section' className='mb-6'>
            <h2 className='mb-4 text-2xl font-semibold'>{address ? t('Edit address') : t('New address')}</h2>
            <form onSubmit={submit} noValidate>
                <div className='grid gap-x-4 sm:grid-cols-2'>
                    {field('recipient_name', t('Recipient name'), { required: true, autoComplete: 'name', maxLength: 100 })}
                    {field('phone', t('Mobile number'), { required: true, type: 'tel', autoComplete: 'tel', placeholder: '01XXXXXXXXX', inputMode: 'tel' })}
                    <div className='mb-4'>
                        <InputLabel htmlFor='division' value={t('Division')} />
                        <select id='division' className={inputClass} value={form.data.division} required
                            onChange={(e) => form.setData((d) => ({ ...d, division: e.target.value, district: '' }))}>
                            <option value='' disabled>{t('Choose a division')}</option>
                            {divisions.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                        </select>
                        <InputError message={form.errors.division} className='mt-1' />
                    </div>
                    <div className='mb-4'>
                        <InputLabel htmlFor='district' value={t('District')} />
                        <select id='district' className={inputClass} value={form.data.district} required disabled={!form.data.division}
                            onChange={(e) => form.setData('district', e.target.value)}>
                            <option value='' disabled>{t('Choose a district')}</option>
                            {districts.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                        </select>
                        <InputError message={form.errors.district} className='mt-1' />
                    </div>
                    {field('upazila', t('Upazila / Thana'), { maxLength: 50 })}
                    {field('area', t('Area'), { maxLength: 100, placeholder: t('e.g. Dhanmondi') })}
                </div>
                {field('address_line', t('House, road, landmark'), { required: true, autoComplete: 'street-address', maxLength: 255 })}
                <div className='grid gap-x-4 sm:grid-cols-2'>
                    {field('postcode', t('Postcode'), { inputMode: 'numeric', maxLength: 4, autoComplete: 'postal-code' })}
                    {field('label', t('Label'), { maxLength: 40, placeholder: t('e.g. Home, Office') })}
                </div>
                <label className='mb-5 flex items-center gap-2 text-sm'>
                    <input type='checkbox' className='h-4 w-4 rounded border-paper-400 text-sage-600'
                        checked={form.data.is_default} onChange={(e) => form.setData('is_default', e.target.checked)} />
                    {t('Use as my default address')}
                </label>
                <div className='flex flex-wrap gap-3'>
                    <SubmitButton processing={form.processing} busyText={t('Saving…')} block={false}>{t('Save address')}</SubmitButton>
                    <Button type='button' variant='ghost' onClick={onDone}>{t('Cancel')}</Button>
                </div>
            </form>
        </Card>
    );
}

function AddressCard({ address, onEdit }) {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const remove = () => {
        if (window.confirm(t('Delete this address?'))) router.delete(`/addresses/${address.id}`, opts);
    };

    return (
        <li className={`rounded-md border p-5 ${address.is_default ? 'border-sage-500 bg-sage-50' : 'border-paper-300 bg-white'} ${busy ? 'opacity-60' : ''}`}>
            <div className='mb-2 flex flex-wrap items-center gap-2'>
                <p className='font-semibold'>{address.recipient_name}</p>
                {address.label && <span className='rounded-full bg-paper-200 px-2 py-0.5 text-xs'>{address.label}</span>}
                {address.is_default && <span className='rounded-full bg-sage-600 px-2 py-0.5 text-xs text-white'>{t('Default')}</span>}
            </div>
            <p className='flex gap-2 text-sm text-ink-muted'>
                <FiMapPin aria-hidden className='mt-0.5 shrink-0' />
                <span>
                    {address.address_line}
                    <br />
                    {[address.area, address.upazila, address.district_name, address.division_name].filter(Boolean).join(', ')}
                    {address.postcode ? ` - ${address.postcode}` : ''}
                </span>
            </p>
            <p className='mt-1 flex items-center gap-2 text-sm text-ink-muted'><FiPhone aria-hidden /> {address.phone}</p>
            <div className='mt-4 flex flex-wrap gap-2'>
                <Button size='sm' variant='outline' onClick={onEdit}><FiEdit2 aria-hidden /> {t('Edit')}</Button>
                {!address.is_default && (
                    <Button size='sm' variant='ghost' onClick={() => router.patch(`/addresses/${address.id}/default`, {}, opts)}>
                        <FiStar aria-hidden /> {t('Make default')}
                    </Button>
                )}
                <Button size='sm' variant='ghost' onClick={remove}><FiTrash2 aria-hidden /> {t('Delete')}</Button>
            </div>
        </li>
    );
}

export default function Addresses({ addresses, divisions, max }) {
    const { t, n } = useT();
    const { flash, errors } = usePage().props;
    // 'new', an address id, or null. Open the form straight away when there is nothing saved yet.
    const [editing, setEditing] = useState(addresses.length === 0 ? 'new' : null);
    const current = typeof editing === 'number' ? addresses.find((a) => a.id === editing) : null;

    return (
        <div className='flex justify-center px-4 py-10 md:py-14'>
            <Head title={t('My addresses')} />
            <div className='w-full max-w-3xl'>
                <PageHeader eyebrow={t('Account')} title={t('My addresses')} className='mb-6'
                    actions={editing === null && addresses.length < max && (
                        <Button onClick={() => setEditing('new')}><FiPlus aria-hidden /> {t('Add address')}</Button>
                    )} />
                <Alert tone='success' className='mb-6'>{flash?.success}</Alert>
                <Alert tone='danger' className='mb-6'>{errors?.address}</Alert>

                {editing !== null && (
                    <AddressForm key={editing} address={current} divisions={divisions} onDone={() => setEditing(null)} />
                )}

                {addresses.length > 0 && (
                    <ul className='grid gap-4 sm:grid-cols-2'>
                        {addresses.map((a) => <AddressCard key={a.id} address={a} onEdit={() => setEditing(a.id)} />)}
                    </ul>
                )}
                <p className='mt-6 text-xs text-ink-muted'>
                    {t('Only you can see your addresses. Each order keeps its own copy, so editing an address later never changes an old order. Up to :count addresses.', { count: n(max) })}
                </p>
            </div>
        </div>
    );
}
