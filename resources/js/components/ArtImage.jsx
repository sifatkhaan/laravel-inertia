/** Artwork image, or a soft placeholder while the resized copies are still being made. */
export default function ArtImage({ src, alt = '', className = '' }) {
    if (!src) {
        return (
            <div className={`flex items-center justify-center bg-gray-100 text-gray-500 text-sm aspect-[4/3] w-full ${className}`}>
                Image is being prepared…
            </div>
        );
    }

    return <img src={src} alt={alt} loading="lazy" className={className} />;
}
