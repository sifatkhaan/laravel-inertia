<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\OrderItem;
use App\Services\Certificates;
use Illuminate\Http\Request;

/**
 * Certificates of Authenticity (step 5.2). Anyone with the code can check it: the page shows the artwork, the
 * artist and whether it is still valid, never who owns it. The printable certificate, with the owner's name,
 * is only for the buyer.
 */
class CertificateController extends Controller
{
    /** "Check a certificate": the form, and the answer for a typed code. */
    public function lookup(Request $request)
    {
        $typed = (string) $request->query('code', '');
        if ($typed !== '') {
            $code = Certificates::normalise($typed);
            if ($code !== '' && Certificate::where('code', $code)->exists()) {
                return redirect()->route('certificates.show', $code);
            }
        }

        return inertia('Certificates/Check', ['typed' => mb_substr($typed, 0, 30), 'notFound' => $typed !== '']);
    }

    public function show(string $code)
    {
        $certificate = Certificate::where('code', Certificates::normalise($code))->firstOrFail();

        return inertia('Certificates/Show', ['certificate' => $this->describe($certificate), 'owner' => null, 'printable' => false]);
    }

    /** The buyer's own copy, to print or save as PDF. */
    public function mine(Request $request, string $number, int $item)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
        $line = $order->items()->findOrFail($item);
        $certificate = Certificates::for($line);
        abort_unless($certificate, 404);

        return inertia('Certificates/Show', [
            'certificate' => $this->describe($certificate),
            'owner' => $request->user()->name,
            'printable' => true,
            'back' => route('orders.show', $order->number, false),
        ]);
    }

    private function describe(Certificate $certificate): array
    {
        /** @var OrderItem $item */
        $item = $certificate->orderItem()->with(['variant.artwork' => fn ($q) => $q->withTrashed()->with('artist', 'media')])->first();
        $artwork = $item?->variant?->artwork;
        $artist = $artwork?->artist;

        return [
            'code' => $certificate->code,
            'url' => $certificate->verifyUrl(),
            'issued_at' => $certificate->issued_at->toIso8601String(),
            'valid' => $certificate->isValid(),
            'title' => $artwork?->translated('title') ?? $item?->title,
            'artist' => $artist?->display_name,
            'edition' => \App\Services\Editions::describe($item?->variant, $item?->edition_number),
            'year' => $artwork?->year_created,
            'kind' => $artwork?->kind,
            'surface' => $artwork?->surface,
            'size' => $artwork && $artwork->width ? implode(' × ', array_map(fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'),
                array_filter([$artwork->width, $artwork->height, $artwork->depth]))) . ' ' . $artwork->unit : null,
            'image_url' => $artwork?->imageUrl('medium'),
            'artwork_url' => $artwork && !$artwork->trashed() ? $artwork->publicUrl(false) : null,
        ];
    }
}
