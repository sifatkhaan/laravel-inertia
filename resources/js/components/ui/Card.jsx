/** White panel with a thin warm border; `padded={false}` for edge-to-edge content. */
export default function Card({ as: Tag = 'div', padded = true, className = '', children, ...props }) {
    return (
        <Tag className={`rounded-md border border-paper-300 bg-white shadow-soft ${padded ? 'p-5 md:p-6' : ''} ${className}`} {...props}>
            {children}
        </Tag>
    );
}
