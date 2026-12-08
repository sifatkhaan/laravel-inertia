import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import { useState } from 'react'
import ArtImage from '../components/ArtImage';
import { inputClass } from '../components/FormField';
import Button from '../components/ui/Button';
import Card from '../components/ui/Card';
import Container from '../components/ui/Container';
import PageHeader from '../components/ui/PageHeader';
import Price from '../components/ui/Price';
import { useT } from '../lib/i18n';

// Quick sale page; the real cart and checkout come in Phase 3.
export default function SellItem({ item }) {
    const [quantity, setQuantity] = useState(1);
    const [loading, setLoading] = useState(false);
    const { t, taka } = useT();

    const giftWrap = 120 + (quantity - 1) * 50;
    const shippingCost = 100 + (quantity - 1) * 20;
    const subTotal = Number(item.price) * quantity;
    const grandTotal = giftWrap + shippingCost + subTotal;

    const handleSell = async () => {
        if (quantity <= 0) {
            alert(t('Quantity must be at least 1.'));
            return;
        }
        setLoading(true)
        try {
            const res = await axios.post('/sell-item', { artwork_id: item.id, quantity });
            alert(res.data.message);
            router.reload();
        } catch (error) {
            alert(error.response?.data?.error || error.response?.data?.message || t('Something went wrong. Please try again.'))
        }
        setLoading(false);
    }

    const row = (label, amount, strong = false) => (
        <div className={`flex justify-between py-2 ${strong ? 'font-semibold text-ink' : 'text-ink-muted'}`}>
            <span>{label}</span><span className='tabular-nums'>{taka(amount)}</span>
        </div>
    );

    return (
        <Container className='py-10 md:py-14'>
            <Head title={t('Buy :title', { title: item.title })} />
            <PageHeader eyebrow={t('Checkout')} title={t('Your order')} className='mb-8' />
            <div className='grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]'>
                <Card className='flex flex-col gap-5 sm:flex-row sm:items-center'>
                    <div className='w-28 shrink-0 overflow-hidden rounded bg-paper-200'>
                        <ArtImage src={item.thumb_url ?? item.image_url} alt={item.title} className='aspect-square w-full object-cover' />
                    </div>
                    <div className='flex-1'>
                        <h2 className='text-2xl font-semibold'>{item.title}</h2>
                        <Price amount={item.price} className='text-lg text-ink-muted' />
                    </div>
                    <div>
                        <label htmlFor="quantity" className='text-sm text-ink-muted'>{t('Quantity')}</label>
                        <input
                            id="quantity"
                            type="number"
                            min="1"
                            max={item.stock || undefined}
                            value={quantity}
                            onChange={(e) => setQuantity(Math.max(1, parseInt(e.target.value, 10) || 1))}
                            className={`${inputClass} w-24`}
                        />
                    </div>
                </Card>

                <Card>
                    <h2 className='mb-3 text-2xl font-semibold'>{t('Summary')}</h2>
                    <div className='divide-y divide-paper-200 text-sm'>
                        {row(t('Subtotal'), subTotal)}
                        {row(t('Gift wrap'), giftWrap)}
                        {row(t('Shipping'), shippingCost)}
                    </div>
                    <div className='mt-2 flex items-baseline justify-between border-t border-paper-300 pt-4'>
                        <span className='font-medium'>{t('Total')}</span>
                        <Price amount={grandTotal} className='text-2xl' />
                    </div>
                    <Button size="lg" block className='mt-6' loading={loading} onClick={handleSell}>
                        {loading ? t('Processing…') : t('Confirm order')}
                    </Button>
                </Card>
            </div>
        </Container>
    )
}
