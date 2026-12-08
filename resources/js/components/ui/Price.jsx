import { useT } from '../../lib/i18n';

/** Taka amount with lakh grouping, in the page language: ৳ 2,50,000 / ৳ ২,৫০,০০০. */
export default function Price({ amount, className = '' }) {
    const { taka } = useT();
    return <span className={`font-display font-semibold tabular-nums ${className}`}>{taka(amount)}</span>;
}
