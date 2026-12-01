<!DOCTYPE html>
<html lang="en">
<head>
@include("front.layouts.head")
{!! app(\App\Services\AnalyticsTracking::class)->customCode($__env->yieldContent("header-section")) !!}
</head>
@php
    $themeBodyClass = trim((string) ($setting_data['frontend_theme_class'] ?? 'client-theme-base'));
    $pageBodyClass = trim($__env->yieldContent('body-class'));
@endphp
<body class="{{ trim($themeBodyClass . ' ' . $pageBodyClass) }}">
@include("front.layouts.header")
@yield("container")
@include("front.partials.sticky-book-now")
@include("front.layouts.footer")
{!! app(\App\Services\AnalyticsTracking::class)->customCode($__env->yieldContent("footer-section")) !!}
</body>
</html>
