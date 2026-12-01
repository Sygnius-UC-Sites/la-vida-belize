@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); $websiteData = app(\App\Services\WebsiteData::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'About Owner — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Contact Brad, owner of La Vida Belize in Placencia.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero"><img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900"><div class="wrap"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div></section>
<section class="page-copy"><div class="wrap">
<p class="prose">{{ str_replace(':owner_name', $websiteData->setting('owner_name', 'Brad'), $siteContent->text($data ?? null, 'content_003')) }}</p>
<div class="contact-grid" style="margin-top:36px">
<div class="contact-card"><h3>{{ $siteContent->text($data ?? null, 'content_004') }}</h3><p><a href="{{ 'tel:'.preg_replace('/[^0-9+]/', '', $websiteData->setting('mobile')) }}">{{ $websiteData->setting('mobile', '+1 (877) 823-5493') }}</a></p></div>
<div class="contact-card"><h3>{{ $siteContent->text($data ?? null, 'content_007') }}</h3><p><a href="{{ 'mailto:'.$websiteData->setting('email', 'info@lavidabelize.com') }}">{{ $websiteData->setting('email', 'info@lavidabelize.com') }}</a></p></div>
</div>
<a class="button primary" href="{{ $siteContent->link($data ?? null, 'booking_cta_url') }}" style="margin-top:36px">{{ $siteContent->text($data ?? null, 'content_009') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
</div></section>
</main>
@endsection
