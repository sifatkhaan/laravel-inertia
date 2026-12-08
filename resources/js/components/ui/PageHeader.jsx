/** Page title block: small label, serif title, optional text and actions. */
export default function PageHeader({ eyebrow, title, subtitle, actions, className = '' }) {
    return (
        <div className={`flex flex-col gap-4 md:flex-row md:items-end md:justify-between ${className}`}>
            <div>
                {eyebrow && <p className="eyebrow mb-2">{eyebrow}</p>}
                <h1 className="text-3xl md:text-4xl font-semibold">{title}</h1>
                {subtitle && <p className="mt-2 max-w-2xl text-ink-muted">{subtitle}</p>}
            </div>
            {actions && <div className="flex gap-2">{actions}</div>}
        </div>
    );
}
