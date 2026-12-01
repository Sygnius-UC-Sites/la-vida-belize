@once
@php
    $analyticsTracking = app(\App\Services\AnalyticsTracking::class);
    $analyticsConfig = $analyticsTracking->configuration(request());
    $analyticsCms = $cms ?? $cmsPage ?? $data ?? null;
    $analyticsCheckout = $analyticsCms instanceof \App\Models\Cms && $analyticsCms->templete === 'checkout';
@endphp
<meta name="referrer" content="origin">
@if($analyticsConfig['enabled'])
<script id="vidaAnalyticsConfig" type="application/json">{!! json_encode(['config' => $analyticsConfig, 'events' => $analyticsTracking->pageEvents(request(), ['property' => $property ?? null, 'data' => $data ?? null, 'quote' => $quote ?? null, 'checkoutCurrency' => $checkoutCurrency ?? null, 'is_checkout' => $analyticsCheckout])], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ asset('js/tracking.js') }}?v={{ @filemtime(public_path('js/tracking.js')) ?: 1 }}"></script>
@endif
@endonce
