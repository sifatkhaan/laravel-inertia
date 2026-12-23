@php
    $bn = app()->getLocale() === 'bn';
    $digits = fn ($v) => $bn ? strtr((string) $v, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : (string) $v;
    $taka = fn ($v) => '৳ ' . $digits(\Illuminate\Support\Number::format((float) $v, precision: ((float) $v == floor((float) $v)) ? 0 : 2, locale: 'en_IN'));
    $day = fn ($d) => $d ? $digits($d->copy()->locale(app()->getLocale())->translatedFormat('j F Y')) : '';
    $methods = ['cod' => __('Cash on delivery'), 'manual_bkash' => 'bKash', 'manual_nagad' => 'Nagad', 'sslcommerz' => __('Online payment')];
    $paymentStates = ['unpaid' => __('Not paid yet'), 'cod_pending' => __('Pay on delivery'), 'paid' => __('Paid'),
        'partially_refunded' => __('Partly refunded'), 'refunded' => __('Refunded')];
@endphp
<html lang="{{ app()->getLocale() }}">
<head>
<style>
    body { font-size: 10.5pt; color: #2b2925; }
    .muted { color: #6b665d; }
    .small { font-size: 8.5pt; }
    .label { font-size: 8pt; color: #6b665d; text-transform: uppercase; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 14pt; }
    table.items th { text-align: left; font-size: 8.5pt; color: #6b665d; border-bottom: 1.5pt solid #2b2925; padding: 5pt 4pt; }
    table.items td { padding: 7pt 4pt; border-bottom: 0.5pt solid #ddd6c8; vertical-align: top; }
    .num { text-align: right; }
    table.totals { margin-left: auto; margin-top: 10pt; border-collapse: collapse; }
    table.totals td { padding: 3pt 4pt; }
</style>
</head>
<body>
<table width="100%"><tr>
    <td valign="top">
        <div style="font-size: 20pt; font-weight: bold;">{{ __('Borno Bilash') }}</div>
        <div class="muted small">{{ __('Original art from Bangladesh') }} · {{ parse_url(config('app.url'), PHP_URL_HOST) }}</div>
    </td>
    <td valign="top" align="right">
        <div style="font-size: 15pt; font-weight: bold;">{{ __('Invoice') }}</div>
        <div style="font-weight: bold;">{{ $order->number }}</div>
        <div class="muted small">{{ $day($order->placed_at) }}</div>
        @if ($order->status->value === 'cancelled')<div style="color: #a2382b; font-weight: bold;">{{ __('Cancelled') }}</div>@endif
    </td>
</tr></table>

<table width="100%" style="margin-top: 16pt;"><tr>
    <td valign="top" width="33%">
        <div class="label">{{ __('Bill to') }}</div>
        <div style="font-weight: bold;">{{ $customer->name }}</div>
        <div>{{ $customer->email }}</div>
    </td>
    <td valign="top" width="34%">
        <div class="label">{{ __('Deliver to') }}</div>
        <div style="font-weight: bold;">{{ $address['recipient_name'] ?? '' }} · {{ $digits($address['phone'] ?? '') }}</div>
        <div>{{ $address['address_line'] ?? '' }}</div>
        <div>{{ collect([$address['area'] ?? null, $address['upazila'] ?? null, $address['district_name'] ?? null])->filter()->implode(', ') }}@if (!empty($address['postcode'])) - {{ $digits($address['postcode']) }}@endif</div>
    </td>
    <td valign="top" width="33%">
        <div class="label">{{ __('Payment') }}</div>
        <div style="font-weight: bold;">{{ $methods[$order->payment_method] ?? $order->payment_method }}</div>
        <div>{{ $paymentStates[$order->payment_status->value] ?? $order->payment_status->value }}</div>
        @if ($payment?->transaction_id)<div class="muted small">{{ __('Transaction ID') }}: {{ $payment->transaction_id }}</div>@endif
    </td>
</tr></table>

<table class="items">
    <thead><tr><th>{{ __('Artwork') }}</th><th class="num">{{ __('Price') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
    <tbody>
    @foreach ($order->items as $item)
        <tr>
            <td>
                {{ $item->variant?->artwork ? trim($item->variant->artwork->translated('title') . ($item->variant->label ? ' — ' . __($item->variant->label) : '')) : $item->title }}
                <div class="muted small">{{ __('by :artist', ['artist' => $item->shipment?->artist?->display_name]) }}@if ((float) $item->gift_wrap_fee > 0) · {{ __('Gift wrap') }} {{ $taka($item->gift_wrap_fee) }}@endif</div>
            </td>
            <td class="num">{{ $taka($item->unit_price) }}</td>
            <td class="num">{{ $digits($item->quantity) }}</td>
            <td class="num">{{ $taka($item->line_total) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td class="muted">{{ __('Subtotal') }}</td><td class="num">{{ $taka($order->subtotal) }}</td></tr>
    @if ((float) $order->gift_wrap_total > 0)<tr><td class="muted">{{ __('Gift wrap') }}</td><td class="num">{{ $taka($order->gift_wrap_total) }}</td></tr>@endif
    <tr><td class="muted">{{ __('Delivery') }}</td><td class="num">{{ $taka($order->shipping_total) }}</td></tr>
    @if ((float) $order->discount_total > 0)<tr><td class="muted">{{ __('Coupon') }}</td><td class="num">−{{ $taka($order->discount_total) }}</td></tr>@endif
    @if ((float) $order->insurance_total > 0)<tr><td class="muted">{{ __('Transit insurance') }}</td><td class="num">{{ $taka($order->insurance_total) }}</td></tr>@endif
    <tr><td style="border-top: 1.5pt solid #2b2925; font-weight: bold; font-size: 12pt;">{{ __('Total') }}</td><td class="num" style="border-top: 1.5pt solid #2b2925; font-weight: bold; font-size: 12pt;">{{ $taka($order->grand_total) }}</td></tr>
    @if ((float) $order->deposit_total > 0)
        <tr><td class="muted">{{ __('Advance already paid') }}</td><td class="num">−{{ $taka($order->deposit_total) }}</td></tr>
        <tr><td style="font-weight: bold;">{{ __('Paid with this order') }}</td><td class="num" style="font-weight: bold;">{{ $taka((float) $order->grand_total - (float) $order->deposit_total) }}</td></tr>
    @endif
</table>

<div class="muted small" style="margin-top: 24pt; border-top: 0.5pt solid #ddd6c8; padding-top: 8pt;">
    {{ __('Each artist sends their own work, so your order may come in :count parcels.', ['count' => $digits($order->items->pluck('shipment_id')->unique()->count())]) }}<br>
    {{ __('Thank you for supporting artists from Bangladesh.') }}
</div>
</body>
</html>
