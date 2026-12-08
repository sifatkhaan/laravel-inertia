const TONES = {
    success: 'bg-success-bg border-success-border text-success-text',
    warning: 'bg-warning-bg border-warning-border text-warning-text',
    danger: 'bg-danger-bg border-danger-border text-danger-text',
    info: 'bg-info-bg border-info-border text-info-text',
};

export default function Alert({ tone = 'info', className = '', children }) {
    if (!children) return null;
    return (
        <div role={tone === 'danger' ? 'alert' : 'status'} className={`rounded border px-4 py-3 text-sm ${TONES[tone]} ${className}`}>
            {children}
        </div>
    );
}
