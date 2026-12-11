@php
    $bn = app()->getLocale() === 'bn';
    $digits = fn ($v) => $bn ? strtr((string) $v, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : (string) $v;
    $day = fn ($d) => $d ? $digits(\Illuminate\Support\Carbon::parse($d)->locale(app()->getLocale())->translatedFormat('j F Y')) : '';
    $row = fn ($label, $value) => $value ? '<tr><td class="k">' . e($label) . '</td><td>' . e($value) . '</td></tr>' : '';
@endphp
<html lang="{{ app()->getLocale() }}">
<head>
<style>
    body { color: #2b2925; font-size: 11pt; }
    .frame { border: 2pt solid #5f7356; padding: 22pt; }
    .k { color: #6b665d; width: 32%; padding: 4pt 0; vertical-align: top; }
    td { padding: 4pt 0; }
</style>
</head>
<body>
<div class="frame">
    <div style="text-align: center; font-size: 22pt; font-weight: bold;">{{ __('Borno Bilash') }}</div>
    <div style="text-align: center; font-size: 15pt; margin-top: 6pt;">{{ __('Certificate of Authenticity') }}</div>
    @unless ($c['valid'])
        <div style="text-align: center; color: #a2382b; font-weight: bold; margin-top: 8pt;">{{ __('This certificate is no longer valid.') }}</div>
    @endunless
    @if ($image)
        <div style="text-align: center; margin-top: 16pt;"><img src="{{ $image }}" style="max-height: 70mm; max-width: 120mm;"></div>
    @endif
    <table width="100%" style="margin-top: 16pt;">
        {!! $row(__('Artwork'), $c['title']) !!}
        {!! $row(__('Artist'), $c['artist']) !!}
        {!! $row(__('Edition'), $c['edition'] ?? null) !!}
        {!! $row(__('Year'), $c['year'] ? $digits($c['year']) : null) !!}
        {!! $row(__('Size'), $c['size'] ? $digits($c['size']) : null) !!}
        {!! $row(__('Owner'), $owner) !!}
        {!! $row(__('Issued'), $day($c['issued_at'])) !!}
        {!! $row(__('Certificate number'), $c['code']) !!}
    </table>
    <table width="100%" style="margin-top: 18pt;"><tr>
        <td valign="bottom" class="k" style="width: 70%;">{{ __('Scan the code or visit the address to check this certificate:') }}<br>{{ $c['url'] }}</td>
        <td align="right"><barcode code="{{ $c['url'] }}" type="QR" size="0.9" error="M" disableborder="1" /></td>
    </tr></table>
</div>
</body>
</html>
