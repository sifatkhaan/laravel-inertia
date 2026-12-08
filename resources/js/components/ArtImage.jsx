import { useT } from '../lib/i18n';

/** Artwork image, or a soft placeholder while the resized copies are still being made. */
export default function ArtImage({ src, alt = '', className = '' }) {
    const { t } = useT();
    if (!src) {
        return (
            <div className={`flex aspect-[4/3] w-full items-center justify-center bg-paper-200 text-sm text-ink-muted ${className}`}>
                {t('Image is being prepared…')}
            </div>
        );
    }

    return <img src={src} alt={alt} loading="lazy" decoding="async" className={className} />;
}
