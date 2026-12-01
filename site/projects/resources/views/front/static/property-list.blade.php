@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'Properties — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Casa, Casita and Studio beachfront rentals near Placencia, Belize.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero has-search" id="booking">
<img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900">
<div class="wrap page-hero-copy"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div>
<div class="hero-bottom"><form class="search-panel wrap" id="bookingForm">
<div class="search-cell"><label for="checkinTrigger">{{ $siteContent->text($data ?? null, 'content_003') }}</label><button aria-controls="datePopover" aria-expanded="false" aria-haspopup="dialog" class="booking-trigger" id="checkinTrigger" type="button">{{ $siteContent->text($data ?? null, 'content_004') }}</button><input id="checkin" name="checkin" type="hidden"></div>
<div class="search-cell"><label for="checkoutTrigger">{{ $siteContent->text($data ?? null, 'content_005') }}</label><button aria-controls="datePopover" aria-expanded="false" aria-haspopup="dialog" class="booking-trigger" id="checkoutTrigger" type="button">{{ $siteContent->text($data ?? null, 'content_006') }}</button><input id="checkout" name="checkout" type="hidden"></div>
<div class="search-cell"><label for="guestTrigger">{{ $siteContent->text($data ?? null, 'content_007') }}</label><button aria-controls="guestPopover" aria-expanded="false" aria-haspopup="dialog" class="booking-trigger" id="guestTrigger" type="button">{{ $siteContent->text($data ?? null, 'content_008') }} <span aria-hidden="true" class="booking-chevron">⌄</span></button><input id="guests" name="guests" type="hidden" value="1"></div>
<div class="search-cell"><label for="rental">{{ $siteContent->text($data ?? null, 'content_009') }}</label><select aria-label="{{ $siteContent->text($data ?? null, 'content_010') }}" id="rental"><option value="all">{{ $siteContent->text($data ?? null, 'content_011') }}</option>@foreach(app(\App\Services\WebsiteData::class)->properties() as $rentalProperty)<option value="{{ 'property-'.$rentalProperty->id }}">{{ $rentalProperty->name }}</option>@endforeach<option value="group">{{ $siteContent->text($data ?? null, 'content_015') }}</option></select></div>
<button class="search-submit" type="submit">{{ $siteContent->text($data ?? null, 'content_016') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
</form></div>
</section>
<section class="stays page-copy"><div class="wrap">
<p class="prose">{{ $siteContent->text($data ?? null, 'content_017') }}</p>
<div class="stays-gallery" style="margin-top:36px">
@include('front.partials.property-cards', ['homeCards' => false])
</div>
<p style="margin-top:28px">{{ $siteContent->text($data ?? null, 'content_048') }} <a class="text-link" href="{{ $siteContent->link($data ?? null, 'content_049') }}">{{ $siteContent->text($data ?? null, 'content_050') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a></p>
</div></section>
</main>
@endsection

@section('modals')
@include('front.partials.gallery-modal')
@endsection
