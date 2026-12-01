@php
    $isHome = request()->is('/');
    $isStayDetail = request()->is('stay/*') || request()->is('condos/*') || request()->is('houses/*');
    $hasLocalBooking = $isHome || request()->is('properties') || request()->is('groups');
    $logoHref = $isHome ? '#home' : url('/');
    $bookHref = $websiteData->settingUrl('header_cta_url', $isStayDetail ? '#booking-widget' : ($hasLocalBooking ? '#booking' : url('/') . '#booking'));
    $navCurrent = function (string $path): bool {
        if ($path === '/') {
            return request()->is('/');
        }
        return request()->is(trim($path, '/')) || request()->is(trim($path, '/') . '/*');
    };
    $arrow = '<svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp
<div class="topline">{!! str_replace('✦', '<span>✦</span>', e($websiteData->setting('announcement_text', 'AN INTIMATE BEACHFRONT RETREAT ✦ PLACENCIA PENINSULA, BELIZE'))) !!}</div>
<header class="header" id="header">
<nav aria-label="Main navigation" class="nav">
<a class="logo" href="{{ $logoHref }}"><img class="logo-mark" src="{{ $websiteData->media($websiteData->setting('header_logo') ?: 'assets/logo.png') }}" width="160" height="160" alt="{{ $brandName }}"></a>
<div class="nav-links" id="navLinks">
@foreach($websiteData->links('nav_menu', [
    ['label'=>'Home','url'=>'/'], ['label'=>'About Us','url'=>'/about-us'], ['label'=>'About Owner','url'=>'/about-owner'], ['label'=>'Properties','url'=>'/properties'], ['label'=>'FAQs','url'=>'/faq'], ['label'=>'Attractions','url'=>'/attractions'], ['label'=>'Contact Us','url'=>'/contact']
]) as $navLink)
@if(!empty($navLink['children']))
<details class="nav-dropdown"><summary>{{ $navLink['label'] }}</summary><div class="nav-dropdown-links">@foreach($navLink['children'] as $childLink)<a href="{{ $childLink['url'] }}">{{ $childLink['label'] }}</a>@endforeach</div></details>
@else
<a href="{{ $navLink['url'] }}" @class(['is-current'=>url()->current() === $navLink['url']])>{{ $navLink['label'] }}</a>
@endif
@endforeach
</div>
<a class="nav-cta" href="{{ $bookHref }}">{{ $websiteData->setting('header_cta_label', 'Book Now') }} {!! $arrow !!}</a>
<button aria-controls="navLinks" aria-expanded="false" aria-label="{{ $websiteData->copy('navigation_open_label') }}" class="menu-toggle" id="menuToggle">☰</button>
</nav>
</header>
