const TONES = {
    neutral: 'bg-paper-200 text-ink-700',
    sage: 'bg-sage-100 text-sage-800',
    clay: 'bg-clay-50 text-clay-700',
    success: 'bg-success-bg text-success-text',
    warning: 'bg-warning-bg text-warning-text',
    danger: 'bg-danger-bg text-danger-text',
    info: 'bg-info-bg text-info-text',
};

export default function Badge({ tone = 'neutral', className = '', children }) {
    return (
        <span className={`inline-flex items-center rounded-sm px-2 py-0.5 text-xs font-medium ${TONES[tone]} ${className}`}>
            {children}
        </span>
    );
}
