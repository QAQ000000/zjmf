{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<sitemap><loc>{{ app(\App\Services\Catalog\PublicSite::class)->url('/catalog/sitemap/catalog-1.xml') }}</loc></sitemap>
@foreach($items as $item)
<sitemap><loc>{{ $item['url'] }}</loc></sitemap>
@endforeach
</sitemapindex>
