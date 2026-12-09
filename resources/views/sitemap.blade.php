{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($urls as $url)
    <url>
        <loc>{{ $url['loc'] }}</loc>
@if (!empty($url['lastmod']))
        <lastmod>{{ $url['lastmod']->toAtomString() }}</lastmod>
@endif
@if (!empty($url['changefreq']))
        <changefreq>{{ $url['changefreq'] }}</changefreq>
@endif
        <priority>{{ $url['priority'] }}</priority>
@if (!empty($url['image']))
        <image:image>
            <image:loc>{{ $url['image'] }}</image:loc>
            <image:title>{{ $url['title'] }}</image:title>
        </image:image>
@endif
    </url>
@endforeach
</urlset>
