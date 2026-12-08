/** Taka amount with South Asian grouping: ৳ 2,50,000. */
export function formatTaka(amount) {
    if (amount === null || amount === undefined || amount === '') return '—';
    const value = Number(amount);
    return `৳ ${value.toLocaleString('en-IN', { maximumFractionDigits: Number.isInteger(value) ? 0 : 2 })}`;
}

export default function Price({ amount, className = '' }) {
    return <span className={`font-display font-semibold tabular-nums ${className}`}>{formatTaka(amount)}</span>;
}
