import { FiShield } from 'react-icons/fi';
import Price from './ui/Price';
import { useT } from '../lib/i18n';

/**
 * Valuable artworks (step 3.8): the insurance line in an order summary, and a short note on how such a parcel
 * travels. Renders nothing when every parcel is standard.
 */
export default function SecuredDelivery({ delivery }) {
    const { t } = useT();
    const parcels = delivery?.parcels ?? [];
    const byHand = parcels.some((p) => p.tier === 'white_glove');
    const secured = parcels.some((p) => p.tier === 'secured');
    if (!byHand && !secured) {
        return null;
    }

    return (
        <>
            <div className='flex justify-between'>
                <dt>{t('Transit insurance')}</dt>
                <dd><Price amount={delivery.insurance} /></dd>
            </div>
            <p className='flex gap-2 rounded bg-sage-50 p-3 text-xs text-sage-900'>
                <FiShield aria-hidden className='mt-0.5 shrink-0' />
                <span>
                    {byHand
                        ? t('A valuable artwork: it is handed to you in person at an agreed time, insured, and only against a code you give after checking it.')
                        : t('A valuable artwork: it travels insured with secured delivery, and is handed over only against a code you give after checking it.')}
                </span>
            </p>
        </>
    );
}
