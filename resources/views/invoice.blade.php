@php
    $bn = app()->getLocale() === 'bn';
    $digits = fn ($v) => $bn ? strtr((string) $v, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : (string) $v;
    $taka = fn ($v) => '৳ ' . $digits(\Illuminate\Support\Number::format((float) $v, precision: ((float) $v == floor((float) $v)) ? 0 : 2, locale: 'en_IN'));
    $day = fn ($d) => $d ? $digits($d->copy()->locale(app()->getLocale())->translatedFormat('j F Y')) : '';
    $methods = ['cod' => __('Cash on delivery'), 'manual_bkash' => 'bKash', 'manual_nagad' => 'Nagad', 'sslcommerz' => __('Online payment')];
    $paymentStates = ['unpaid' => __('Not paid yet'), 'cod_pending' => __('Pay on delivery'), 'paid' => __('Paid'),
        'partially_refunded' => __('Partly refunded'), 'refunded' => __('Refunded')];
    $byParcel = $order->items->groupBy('shipment_id');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Invoice') }} {{ $order->number }} - {{ __('Borno Bilash') }}</title>
    @vite('resources/css/app.css')
    <style>
        body { background: #f4f1ea; color: #2b2925; }
        .sheet { max-width: 800px; margin: 24px auto; background: #fff; padding: 40px; border: 1px solid #e3ddd0; border-radius: 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #6b665d; border-bottom: 2px solid #2b2925; padding: 8px 6px; }
        td { padding: 10px 6px; border-bottom: 1px solid #ebe6dc; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .meta { text-align: right; }
        .muted { color: #6b665d; }
        .toolbar { max-width: 800px; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; padding: 0 12px; }
        .toolbar button { background: #5f7356; color: #fff; border-radius: 6px; padding: 8px 16px; font-weight: 500; }
        @media (max-width: 640px) { .sheet { margin: 12px; padding: 20px; } table { font-size: 13px; } .meta { text-align: left; } }
        @media print {
            @page { size: A4; margin: 14mm; }
            body { background: #fff; }
            .sheet { margin: 0; border: 0; padding: 0; max-width: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body class="font-sans">
    <div class="toolbar">
        <a href="{{ route('orders.invoice.pdf', $order->number) }}" style="background:#fff;color:#2b2925;border:1px solid #c9c1b1;border-radius:6px;padding:8px 16px;font-weight:500">{{ __('Download PDF') }}</a>
        <button type="button" id="print-invoice">{{ __('Print') }}</button>
    </div>
    <main class="sheet">
        <header style="display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin-bottom:28px">
            <div>
                <p class="font-display" style="font-size:30px;font-weight:600;line-height:1">{{ __('Borno Bilash') }}</p>
                <p class="muted" style="font-size:13px;margin-top:6px">{{ __('Original art from Bangladesh') }} · {{ parse_url(config('app.url'), PHP_URL_HOST) }}</p>
            </div>
            <div class="meta">
                <p style="font-size:22px;font-weight:600">{{ __('Invoice') }}</p>
                <p style="font-family:ui-monospace,monospace;font-weight:600">{{ $order->number }}</p>
                <p class="muted" style="font-size:13px">{{ $day($order->placed_at) }}</p>
                @if ($order->status->value === 'cancelled')
                    <p style="color:#a2382b;font-weight:600;margin-top:4px">{{ __('Cancelled') }}</p>
                @endif
            </div>
        </header>

        <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin-bottom:28px;font-size:14px">
            <div>
                <p class="muted" style="font-size:12px;text-transform:uppercase;letter-spacing:.04em">{{ __('Bill to') }}</p>
                <p style="font-weight:600">{{ $customer->name }}</p>
                <p>{{ $customer->email }}</p>
            </div>
            <div>
                <p class="muted" style="font-size:12px;text-transform:uppercase;letter-spacing:.04em">{{ __('Deliver to') }}</p>
                <p style="font-weight:600">{{ $address['recipient_name'] ?? '' }} · {{ $digits($address['phone'] ?? '') }}</p>
                <p>{{ $address['address_line'] ?? '' }}</p>
                <p>{{ collect([$address['area'] ?? null, $address['upazila'] ?? null, $address['district_name'] ?? null])->filter()->implode(', ') }}@if (!empty($address['postcode'])) - {{ $digits($address['postcode']) }}@endif</p>
            </div>
            <div>
                <p class="muted" style="font-size:12px;text-transform:uppercase;letter-spacing:.04em">{{ __('Payment') }}</p>
                <p style="font-weight:600">{{ $methods[$order->payment_method] ?? $order->payment_method }}</p>
                <p>{{ $paymentStates[$order->payment_status->value] ?? $order->payment_status->value }}</p>
                @if ($payment?->transaction_id)
                    <p class="muted">{{ __('Transaction ID') }}: <span style="font-family:ui-monospace,monospace">{{ $payment->transaction_id }}</span></p>
                @endif
            </div>
        </section>

        <table>
            <thead>
                <tr><th>{{ __('Artwork') }}</th><th class="num">{{ __('Price') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Total') }}</th></tr>
            </thead>
            <tbody>
                @foreach ($byParcel as $items)
                    @foreach ($items as $item)
                        <tr>
                            <td>
                                {{ $item->variant?->artwork ? trim($item->variant->artwork->translated('title') . ($item->variant->label ? ' — ' . __($item->variant->label) : '')) : $item->title }}
                                <span class="muted" style="display:block;font-size:12px">
                                    {{ __('by :artist', ['artist' => $item->shipment?->artist?->display_name]) }}@if ((float) $item->gift_wrap_fee > 0) · {{ __('Gift wrap') }} {{ $taka($item->gift_wrap_fee) }}@endif
                                </span>
                            </td>
                            <td class="num">{{ $taka($item->unit_price) }}</td>
                            <td class="num">{{ $digits($item->quantity) }}</td>
                            <td class="num">{{ $taka($item->line_total) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <table style="width:auto;margin-left:auto;margin-top:16px;min-width:260px">
            <tr><td class="muted" style="border:0;padding:4px 6px">{{ __('Subtotal') }}</td><td class="num" style="border:0;padding:4px 6px">{{ $taka($order->subtotal) }}</td></tr>
            @if ((float) $order->gift_wrap_total > 0)
                <tr><td class="muted" style="border:0;padding:4px 6px">{{ __('Gift wrap') }}</td><td class="num" style="border:0;padding:4px 6px">{{ $taka($order->gift_wrap_total) }}</td></tr>
            @endif
            <tr><td class="muted" style="border:0;padding:4px 6px">{{ __('Delivery') }}</td><td class="num" style="border:0;padding:4px 6px">{{ $taka($order->shipping_total) }}</td></tr>
            @if ((float) $order->discount_total > 0)
                <tr><td class="muted" style="border:0;padding:4px 6px">{{ __('Coupon') }}</td><td class="num" style="border:0;padding:4px 6px">−{{ $taka($order->discount_total) }}</td></tr>
            @endif
            @if ((float) $order->insurance_total > 0)
                <tr><td class="muted" style="border:0;padding:4px 6px">{{ __('Transit insurance') }}</td><td class="num" style="border:0;padding:4px 6px">{{ $taka($order->insurance_total) }}</td></tr>
            @endif
            <tr><td style="border-top:2px solid #2b2925;border-bottom:0;font-weight:700;font-size:16px">{{ __('Total') }}</td><td class="num" style="border-top:2px solid #2b2925;border-bottom:0;font-weight:700;font-size:16px">{{ $taka($order->grand_total) }}</td></tr>
            @if ((float) $order->deposit_total > 0)
                <tr><td class="muted" style="border:0;padding:4px 6px">{{ __('Advance already paid') }}</td><td class="num" style="border:0;padding:4px 6px">−{{ $taka($order->deposit_total) }}</td></tr>
            @endif
        </table>

        <footer class="muted" style="margin-top:36px;font-size:12px;border-top:1px solid #ebe6dc;padding-top:12px">
            <p>{{ __('Each artist sends their own work, so your order may come in :count parcels.', ['count' => $digits($byParcel->count())]) }}</p>
            <p>{{ __('Thank you for supporting artists from Bangladesh.') }}</p>
        </footer>
    </main>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('print-invoice')?.addEventListener('click', () => window.print());</script>
</body>
</html>
