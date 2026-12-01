@php
    $websiteData = $websiteData ?? app(\App\Services\WebsiteData::class);
    $siteSettings = $websiteData->settings();
    $brandName = $websiteData->setting('website', 'La Vida Belize');
    $cmsPage = ($cms ?? null) instanceof \App\Models\Cms ? $cms : ((($data ?? null) instanceof \App\Models\Cms) ? $data : null);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#123c3a">
<meta name="description" content="@yield('description', optional($data ?? null)->meta_description)">
<title>@yield('title', optional($data ?? null)->meta_title ?? ($setting_data['website'] ?? 'La Vida Belize'))</title>
@if(!empty(optional($cmsPage ?? ($data ?? null))->meta_keywords))
<meta name="keywords" content="{{ optional($cmsPage ?? ($data ?? null))->meta_keywords }}">
@endif
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,400;0,500;0,600;1,400;1,500&display=swap" rel="stylesheet">
@if($websiteData->setting('favicon', 'assets/favicon.svg') !== '')<link rel="icon" href="{{ $websiteData->media($websiteData->setting('favicon', 'assets/favicon.svg')) }}">@endif
<link rel="stylesheet" href="{{ asset('css/styles.css') }}?v={{ @filemtime(public_path('css/styles.css')) ?: 1 }}">
@yield('head')
<style>.finale:before{background-image:linear-gradient(rgba(5,35,37,.68),rgba(5,35,37,.73)),var(--finale-image,url('{{ asset('assets/image-04-5b2cfd65977d.webp') }}'))}</style>
<style>.nav-dropdown{position:relative}.nav-dropdown summary{cursor:pointer;font-size:10px;text-transform:uppercase;letter-spacing:.14em;font-weight:800}.nav-dropdown-links{position:absolute;top:28px;left:-16px;min-width:190px;padding:16px;background:#123c3a;display:grid;gap:18px;z-index:20}@media(max-width:900px){.nav-dropdown summary{padding:14px 0;font-size:13px}.nav-dropdown-links{position:static;padding:0 16px;background:transparent}}</style>
@include('front.partials.analytics')
{!! app(\App\Services\AnalyticsTracking::class)->customCode($siteSettings['common-header-data'] ?? '') !!}
{!! app(\App\Services\AnalyticsTracking::class)->customCode(optional($cmsPage)->header_section) !!}
{!! app(\App\Services\AnalyticsTracking::class)->customCode(optional($cmsPage)->seo_section) !!}
<style>.review-portrait{width:48px;height:48px;object-fit:cover;border-radius:50%;margin-bottom:8px}.review-portrait[hidden]{display:none}</style>
</head>
<body class="@yield('body-class', 'page')" id="top">
@include('front.partials.header')
@yield('content')
@include('front.partials.footer')
@yield('modals')
<script type="application/json" id="websiteData">{!! json_encode($websiteData->payload(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/main.js') }}?v={{ @filemtime(public_path('js/main.js')) ?: 1 }}" defer></script>
@yield('scripts')
{!! app(\App\Services\AnalyticsTracking::class)->customCode(optional($cmsPage)->footer_section) !!}
{!! app(\App\Services\AnalyticsTracking::class)->customCode($siteSettings['common-footer-data'] ?? '') !!}
{!! app(\App\Services\AnalyticsTracking::class)->customCode($siteSettings['chat-bot'] ?? '') !!}
</body>
</html>
