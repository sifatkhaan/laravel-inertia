/** Page width: full on phones, centred with side space on wide screens. */
export default function Container({ as: Tag = 'div', className = '', children }) {
    return <Tag className={`mx-auto w-full max-w-content px-4 md:px-8 ${className}`}>{children}</Tag>;
}
