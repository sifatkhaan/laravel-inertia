import { Link } from '@inertiajs/react';
import { useT } from '../lib/i18n';
import ArtImage from './ArtImage';
import Badge from './ui/Badge';
import Price from './ui/Price';
import SaveButton from './SaveButton';

/** Artwork tile for grids: image, title, artist and price, with a heart to save it (kept outside the link). */
export default function ArtworkCard({ artwork, saveButton = true }) {
    const { t, taka } = useT();
    const soldOut = artwork.stock !== null && artwork.stock !== undefined && artwork.stock <= 0;
    const artist = artwork.artist?.display_name;

    return (
        <div className="group relative">
        <Link href={artwork.url ?? `/items/${artwork.id}`} className="block">
            <div className="relative overflow-hidden rounded-md bg-paper-200">
                <ArtImage
                    src={artwork.image_url}
                    alt={artist ? t(':title by :artist', { title: artwork.title, artist }) : artwork.title}
                    className="aspect-[4/5] w-full object-cover transition duration-400 group-hover:scale-[1.03]"
                />
                {artwork.compare_at_price && !soldOut && <Badge tone="clay" className="absolute left-3 top-3">{t('On discount')}</Badge>}
                {soldOut && <Badge tone="neutral" className="absolute left-3 top-3 bg-white/90">{artwork.prints_from ? t('Original sold · prints') : t('Sold out')}</Badge>}
            </div>
            <div className="mt-3 flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h3 className="truncate font-display text-lg font-semibold leading-snug group-hover:text-sage-700">{artwork.title}</h3>
                    {artist && <p className="truncate text-sm text-ink-muted">{artist}</p>}
                </div>
                <div className="shrink-0 text-right">
                    {soldOut && artwork.prints_from
                        ? <span className="text-sm">{t('Prints from')} <Price amount={artwork.prints_from} className="text-lg" /></span>
                        : <Price amount={artwork.price} className="text-lg" />}
                    {artwork.compare_at_price && <s className="block text-xs text-ink-muted"><span className="sr-only">{t('Earlier price')} </span>{taka(artwork.compare_at_price)}</s>}
                </div>
            </div>
        </Link>
        {saveButton && <SaveButton artworkId={artwork.id} overlay className="absolute right-3 top-3" />}
        </div>
    );
}
