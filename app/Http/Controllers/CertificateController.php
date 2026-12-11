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

    /** The owner's certificate as a PDF file, made on the server, with the checking QR code. */
    public function minePdf(Request $request, string $number, int $item)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
        $certificate = Certificates::for($order->items()->findOrFail($item));
        abort_unless($certificate, 404);
        $c = $this->describe($certificate);
        $html = view('pdf.certificate', ['c' => $c, 'owner' => $request->user()->name, 'image' => $this->imageData($certificate)])->render();

        return response(\App\Services\Pdf::make($html, __('Certificate of Authenticity') . ' ' . $c['code']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="certificate-' . $c['code'] . '.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** The artwork's photo, read from our own disk and turned into a JPEG the PDF can hold (never fetched over the web). */
    private function imageData(Certificate $certificate): ?string
    {
        try {
            $artwork = $certificate->orderItem()->with(['variant.artwork' => fn ($q) => $q->withTrashed()->with('media')])->first()?->variant?->artwork;
            $media = $artwork?->getFirstMedia('images');
            $path = $media ? ($media->hasGeneratedConversion('medium') ? $media->getPath('medium') : $media->getPath()) : null;
            if (!$path || !is_file($path) || !($img = @imagecreatefromstring((string) file_get_contents($path)))) {
                return null;
            }
            ob_start();
            imagejpeg($img, null, 85);
            imagedestroy($img);

            return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
        } catch (\Throwable) {
            return null;
        }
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
