@php
    $isHome = request()->is('/');
    $isStayDetail = request()->is('stay/*') || request()->is('condos/*') || request()->is('houses/*');
    $hasLocalBooking = $isHome || request()->is('properties') || request()->is('groups');
    $mobileBookHref = $websiteData->settingUrl('mobile_booking_url', $isStayDetail ? '#booking-widget' : ($hasLocalBooking ? '#booking' : url('/') . '#booking'));
@endphp
<footer class="footer"><div class="wrap">
<div class="footer-main">
<div class="footer-brand">
<a class="logo" href="{{ url('/') }}"><img class="logo-mark" src="{{ $websiteData->media($websiteData->setting('footer_logo') ?: ($websiteData->setting('header_logo') ?: 'assets/logo.png')) }}" width="160" height="160" alt="{{ $brandName }}"></a>
<p class="footer-blurb">{{ $websiteData->setting('footer_brand_sub', 'Three unique accommodations, a peaceful beachfront setting and a little place to call your own near Placencia, Belize.') }}</p>
</div>
<div><h3>{{ $websiteData->setting('footer_discover_heading', 'Discover') }}</h3>
@foreach($websiteData->links('footer_discover_links', [['label'=>'Home','url'=>'/'],['label'=>'About Us','url'=>'/about-us'],['label'=>'About Owner','url'=>'/about-owner'],['label'=>'Properties','url'=>'/properties'],['label'=>'Attractions','url'=>'/attractions'],['label'=>'Experience','url'=>'/experience'],['label'=>'Group Stays','url'=>'/groups']]) as $footerLink)
<a href="{{ $footerLink['url'] }}">{{ $footerLink['label'] }}</a>
@endforeach
</div>
<div><h3>{{ $websiteData->setting('footer_stay_heading', 'Your stay') }}</h3>
@foreach($websiteData->links('footer_stay_links', [['label'=>'Book Now','url'=>'/#booking'],['label'=>'Guest Reviews','url'=>'/reviews'],['label'=>'FAQs','url'=>'/faq'],['label'=>'Contact Us','url'=>'/contact']]) as $footerLink)
<a href="{{ $footerLink['url'] }}">{{ $footerLink['label'] }}</a>
@endforeach
</div>
<div class="footer-contact"><h3>{{ $websiteData->setting('footer_contact_heading', 'Find us in paradise') }}</h3>
<p class="footer-blurb" style="margin-top:0">{!! nl2br(e($websiteData->setting('address', '204 Plantation, Placencia Road'."\n".'Placencia, Stann Creek, Belize'))) !!}</p>
<a href="mailto:{{ $websiteData->setting('email', 'info@lavidabelize.com') }}">{{ $websiteData->setting('email', 'info@lavidabelize.com') }}</a>
<a href="tel:{{ preg_replace('/[^0-9+]/', '', $websiteData->setting('mobile')) }}">{{ $websiteData->setting('mobile', '+1 (877) 823-5493') }}</a>
<div class="social">@foreach(['facebook'=>'Facebook','instagram'=>'Instagram','twitter'=>'X','youtube'=>'YouTube','linkedin'=>'LinkedIn','pinterest'=>'Pinterest'] as $socialKey=>$socialLabel)@if(preg_match('~^https?://~i', $websiteData->setting($socialKey)))<a href="{{ $websiteData->setting($socialKey) }}" rel="noopener">{{ $socialLabel }}</a>@endif @endforeach</div>
</div>
</div>
<div class="footer-bottom">
<span>{!! strip_tags($websiteData->setting('copyright', '© '.date('Y').' '.$brandName.'.'), '<span><br><strong><em>') !!}</span>
<span>@if($websiteData->visibleLink('/privacy'))<a href="{{ url('/privacy') }}">{{ $websiteData->setting('footer_privacy_label', 'Privacy') }}</a>@endif @if($websiteData->visibleLink('/terms')) · <a href="{{ url('/terms') }}">{{ $websiteData->setting('footer_terms_label', 'Terms') }}</a>@endif</span>
<a class="back-top" href="#top" aria-label="{{ $websiteData->copy('back_top_label') }}">↑</a>
</div>
</div></footer>
<a class="mobile-book" href="{{ $mobileBookHref }}">{{ $websiteData->setting('mobile_booking_label', 'Check dates & book your stay') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
@include('front.partials.booking-popovers')
