import { useT } from '../lib/i18n';

/** Artwork image, or a soft placeholder while the resized copies are still being made. */
export default function ArtImage({ src, alt = '', className = '', eager = false }) {
    const { t } = useT();
    if (!src) {
        return (
            <div className={`flex items-center justify-center bg-paper-200 text-center text-sm text-ink-muted ${className.includes('aspect-') ? '' : 'aspect-[4/3] w-full'} ${className}`}>
                {t('Image is being prepared…')}
            </div>
        );
    }

    // No right-click "Save image" or dragging to the desktop. It only stops casual copying (a screenshot still works),
    // which is why the large pictures also carry the watermark.
    return (
        <img src={src} alt={alt} loading={eager ? 'eager' : 'lazy'} decoding="async" className={`select-none ${className}`}
            draggable={false} onContextMenu={(e) => e.preventDefault()} style={{ WebkitTouchCallout: 'none' }} />
    );
}
