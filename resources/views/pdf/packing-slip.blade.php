@php
    $bn = app()->getLocale() === 'bn';
    $digits = fn ($v) => $bn ? strtr((string) $v, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : (string) $v;
    $taka = fn ($v) => '৳ ' . $digits(\Illuminate\Support\Number::format((float) $v, precision: ((float) $v == floor((float) $v)) ? 0 : 2, locale: 'en_IN'));
@endphp
<html lang="{{ app()->getLocale() }}">
<head>
<style>
    body { font-size: 11pt; color: #000; }
    .small { font-size: 9pt; }
    .label { font-size: 8.5pt; text-transform: uppercase; }
    .box { border: 1.5pt solid #000; padding: 12pt; }
    .flag { border: 1.5pt solid #000; padding: 8pt; font-size: 13pt; font-weight: bold; text-align: center; margin-top: 10pt; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 6pt; }
    table.items th { text-align: left; font-size: 9pt; border-bottom: 1.5pt solid #000; padding: 5pt 4pt; }
    table.items td { padding: 7pt 4pt; border-bottom: 0.5pt solid #999; vertical-align: top; }
    .num, table.items th.num { text-align: right; }
</style>
</head>
<body>
{{-- Top part: glued on the box. It never says what is inside or what it is worth. --}}
<div class="box">
    <table width="100%"><tr>
        <td valign="top">
            <div class="label">{{ __('Sender') }}</div>
            <div style="font-weight: bold;">{{ $shipment->artist?->display_name }}</div>
            <div class="small">{{ __('Borno Bilash') }} · {{ parse_url(config('app.url'), PHP_URL_HOST) }}</div>
        </td>
        <td valign="top" align="right">
            <div class="label">{{ __('Order number') }}</div>
            <div style="font-size: 14pt; font-weight: bold;">{{ $shipment->order->number }}</div>
        </td>
    </tr></table>
    <div style="margin-top: 14pt;">
        <div class="label">{{ __('Recipient') }}</div>
        <div style="font-size: 16pt; font-weight: bold;">{{ $address['recipient_name'] ?? '' }}</div>
        <div style="font-size: 14pt; font-weight: bold;">{{ $digits($address['phone'] ?? '') }}</div>
        <div style="font-size: 12pt;">{{ $address['address_line'] ?? '' }}</div>
        <div style="font-size: 12pt;">{{ collect([$address['area'] ?? null, $address['upazila'] ?? null, $address['district_name'] ?? null])->filter()->implode(', ') }}@if (!empty($address['postcode'])) - {{ $digits($address['postcode']) }}@endif</div>
    </div>
    @if ($codAmount !== null)<div class="flag">{{ __('Collect :amount on delivery', ['amount' => $taka($codAmount)]) }}</div>@endif
    @if ($shipment->is_fragile)<div class="flag">{{ __('FRAGILE: handle with care') }}</div>@endif
</div>

<div class="small" style="text-align: center; margin: 14pt 0; border-top: 1pt dashed #000; padding-top: 4pt;">{{ __('Cut here. The top goes on the box, the part below goes inside.') }}</div>

{{-- Bottom part: inside the box. No prices, since it may be a gift. --}}
<div style="font-size: 14pt; font-weight: bold;">{{ __('In this parcel') }} · {{ $shipment->order->number }}</div>
<table class="items">
    <thead><tr><th>{{ __('Artwork') }}</th><th class="num">{{ __('Qty') }}</th></tr></thead>
    <tbody>
    @foreach ($shipment->items as $item)
        <tr>
            <td>{{ $item->variant?->artwork ? trim($item->variant->artwork->translated('title') . ($item->variant->label ? ' — ' . __($item->variant->label) : '')) : $item->title }}
                @if ((float) $item->gift_wrap_fee > 0)<div class="small">{{ __('Gift wrap') }}</div>@endif</td>
            <td class="num">{{ $digits($item->quantity) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<div class="small" style="margin-top: 14pt;">
    {{ __('Please check the artwork when you open the parcel. If something is wrong, take photos and report it from "My orders" on our site.') }}<br>
    {{ __('Thank you for supporting artists from Bangladesh.') }}
</div>
</body>
</html>
