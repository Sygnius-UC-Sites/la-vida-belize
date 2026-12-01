@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); $websiteData = app(\App\Services\WebsiteData::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'Group Stays — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Book Casa, Casita and Studio together for up to 11 guests.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero"><img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900"><div class="wrap"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div></section>
<section class="page-copy"><div class="wrap">
<div class="split-block">
<div class="prose">
<p>{{ $siteContent->text($data ?? null, 'content_003') }}</p>
<p>{{ $siteContent->text($data ?? null, 'content_004') }}</p>
<a class="button primary" href="{{ $siteContent->link($data ?? null, 'content_005') }}">{{ $siteContent->text($data ?? null, 'content_006') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
</div>
<img alt="{{ $siteContent->text($data ?? null, 'content_007') }}" src="{{ $siteContent->image($data ?? null, 'content_008') }}" width="1000" height="800">
</div>
<div class="group-facts" style="display:flex;gap:40px;flex-wrap:wrap">
<div><strong style="font:400 33px var(--serif);display:block">{{ $websiteData->properties()->count() }}</strong><span>{{ $siteContent->text($data ?? null, 'content_010') }}</span></div>
<div><strong style="font:400 33px var(--serif);display:block">{{ $websiteData->properties()->sum('sleeps') }}</strong><span>{{ $siteContent->text($data ?? null, 'content_012') }}</span></div>
<div><strong style="font:400 33px var(--serif);display:block">{{ $siteContent->text($data ?? null, 'content_013') }}</strong><span>{{ $siteContent->text($data ?? null, 'content_014') }}</span></div>
</div>
</div></section>
<section class="inline-book"><div class="hero-bottom" id="booking"><form class="search-panel wrap" id="bookingForm">
<div class="search-cell"><label for="checkinTrigger">{{ $siteContent->text($data ?? null, 'content_015') }}</label><button aria-controls="datePopover" aria-expanded="false" aria-haspopup="dialog" class="booking-trigger" id="checkinTrigger" type="button">{{ $siteContent->text($data ?? null, 'content_016') }}</button><input id="checkin" name="checkin" type="hidden"></div>
<div class="search-cell"><label for="checkoutTrigger">{{ $siteContent->text($data ?? null, 'content_017') }}</label><button aria-controls="datePopover" aria-expanded="false" aria-haspopup="dialog" class="booking-trigger" id="checkoutTrigger" type="button">{{ $siteContent->text($data ?? null, 'content_018') }}</button><input id="checkout" name="checkout" type="hidden"></div>
<div class="search-cell"><label for="guestTrigger">{{ $siteContent->text($data ?? null, 'content_019') }}</label><button aria-controls="guestPopover" aria-expanded="false" aria-haspopup="dialog" class="booking-trigger" id="guestTrigger" type="button">{{ $siteContent->text($data ?? null, 'content_020') }} <span aria-hidden="true" class="booking-chevron">⌄</span></button><input id="guests" name="guests" type="hidden" value="1"></div>
<div class="search-cell"><label for="rental">{{ $siteContent->text($data ?? null, 'content_021') }}</label><select aria-label="{{ $siteContent->text($data ?? null, 'content_022') }}" id="rental"><option value="all">{{ $siteContent->text($data ?? null, 'content_023') }}</option>@foreach(app(\App\Services\WebsiteData::class)->properties() as $rentalProperty)<option value="{{ 'property-'.$rentalProperty->id }}">{{ $rentalProperty->name }}</option>@endforeach<option value="group">{{ $siteContent->text($data ?? null, 'content_027') }}</option></select></div>
<button class="search-submit" type="submit">{{ $siteContent->text($data ?? null, 'content_028') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
</form></div></section>
</main>
@endsection
