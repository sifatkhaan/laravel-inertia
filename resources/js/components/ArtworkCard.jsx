import { Link } from '@inertiajs/react';
import ArtImage from './ArtImage';
import Badge from './ui/Badge';
import Price from './ui/Price';

/** Artwork tile for grids: image, title, artist and price. */
export default function ArtworkCard({ artwork }) {
    const soldOut = artwork.stock !== null && artwork.stock !== undefined && artwork.stock <= 0;

    return (
        <Link href={`/items/${artwork.id}`} className="group block">
            <div className="relative overflow-hidden rounded-md bg-paper-200">
                <ArtImage
                    src={artwork.image_url}
                    alt={[artwork.title, artwork.artist?.display_name].filter(Boolean).join(' by ')}
                    className="aspect-[4/5] w-full object-cover transition duration-400 group-hover:scale-[1.03]"
                />
                {soldOut && <Badge tone="neutral" className="absolute left-3 top-3 bg-white/90">Sold out</Badge>}
            </div>
            <div className="mt-3 flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h3 className="truncate font-display text-lg font-semibold leading-snug group-hover:text-sage-700">{artwork.title}</h3>
                    {artwork.artist?.display_name && <p className="truncate text-sm text-ink-muted">{artwork.artist.display_name}</p>}
                </div>
                <Price amount={artwork.price} className="shrink-0 text-lg" />
            </div>
        </Link>
    );
}
