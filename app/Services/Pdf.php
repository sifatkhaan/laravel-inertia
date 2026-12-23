<?php

namespace App\Services;

use App\Support\BanglaFonts;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Makes PDFs on the server (invoices, certificates). Bangla is joined properly (OpenType shaping) with the site's
 * Hind Siliguri; Latin text uses DejaVu Sans. Only our own HTML goes in: no remote files are fetched.
 */
class Pdf
{
    public static function make(string $html, string $title): string
    {
        $tmp = storage_path('app/mpdf');
        if (!is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fonts = (new FontVariables)->getDefaults()['fontdata'];

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tmp,
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'fontdata' => $fonts + [
                'hindsiliguri' => ['R' => 'HindSiliguri-400.ttf', 'B' => 'HindSiliguri-600.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'dejavusans',
            // The Bangla font has Bangla letters only: punctuation and Latin inside Bangla text come from DejaVu Sans.
            'useSubstitutions' => true,
            'backupSubsFont' => ['dejavusans'],
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new BanglaFonts,
            'margin_top' => 14, 'margin_bottom' => 14, 'margin_left' => 14, 'margin_right' => 14,
            // Never load images or styles from other sites.
            'whitelistStreamWrappers' => [],
        ]);
        $pdf->SetTitle($title);
        $pdf->SetCreator(__('Borno Bilash'));
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /** The label and packing list for one artist's parcel. Shows the customer's address: only once the artist has confirmed it. */
    public static function packingSlip(\App\Models\Shipment $shipment): string
    {
        $shipment->loadMissing(['order', 'artist', 'items.variant.artwork']);
        $address = $shipment->order->shipping_address;

        return self::make(view('pdf.packing-slip', [
            'shipment' => $shipment,
            'address' => $address + ['district_name' => \App\Support\Bangladesh::districtName($address['district'] ?? null)],
            'codAmount' => $shipment->codAmount(),
        ])->render(), __('Packing slip') . ' ' . $shipment->order->number);
    }

    /** An order's invoice, for its own customer. */
    public static function invoice(\App\Models\Order $order, \App\Models\User $customer): string
    {
        $order->loadMissing(['items.variant.artwork', 'items.shipment.artist', 'payments']);
        $html = view('pdf.invoice', [
            'order' => $order,
            'address' => $order->shipping_address + ['district_name' => \App\Support\Bangladesh::districtName($order->shipping_address['district'] ?? null)],
            'customer' => $customer,
            'payment' => $order->payments->sortByDesc('id')->first(),
        ])->render();

        return self::make($html, __('Invoice') . ' ' . $order->number);
    }
}
