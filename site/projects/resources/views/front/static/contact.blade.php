@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); $websiteData = app(\App\Services\WebsiteData::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'Contact — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Contact La Vida Belize in Placencia. Address, phone, email, WhatsApp and a message form.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero contact-hero">
<img alt="{{ $siteContent->text($data ?? null, 'content_001') }}" src="{{ $siteContent->image($data ?? null, 'content_002') }}" width="1600" height="900" fetchpriority="high">
<div class="wrap contact-hero-copy">
<div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_003') }}</div>
<h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1>
<p class="hero-lead">{{ $siteContent->text($data ?? null, 'content_004') }}</p>
</div>
</section>
<section class="contact-body">
<div class="wrap">
<div class="contact-intro">
<div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_005') }}</div>
<h2>{{ $siteContent->text($data ?? null, 'content_006') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_007') }}</p>
</div>
<div class="contact-split">
<aside class="contact-side">
<div class="contact-details">
<h3>{{ $siteContent->text($data ?? null, 'content_008') }}</h3>
<dl>
<div>
<dt>{{ $siteContent->text($data ?? null, 'content_009') }}</dt>
<dd><a href="{{ 'mailto:'.$websiteData->setting('email', 'info@lavidabelize.com') }}">{{ $websiteData->setting('email', 'info@lavidabelize.com') }}</a></dd>
</div>
<div>
<dt>{{ $siteContent->text($data ?? null, 'content_011') }}</dt>
<dd><a href="{{ 'tel:'.preg_replace('/[^0-9+]/', '', $websiteData->setting('mobile')) }}">{{ $websiteData->setting('mobile', '+1 (877) 823-5493') }}</a></dd>
</div>
<div>
<dt>{{ $siteContent->text($data ?? null, 'content_014') }}</dt>
<dd><a href="{{ 'https://wa.me/'.preg_replace('/[^0-9]/', '', $websiteData->setting('whatsapp_number', '+5016278977')) }}">{{ $websiteData->setting('whatsapp_number', '+501-627-8977') }}</a></dd>
</div>
<div>
<dt>{{ $siteContent->text($data ?? null, 'content_017') }}</dt>
<dd>{!! nl2br(e($websiteData->setting('address', '204 Plantation, Placencia Road'."\n".'Placencia, Stann Creek, Belize'))) !!}</dd>
</div>
</dl>
</div>
<div class="contact-map">
<iframe title="{{ $siteContent->text($data ?? null, 'content_020') }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="{{ $websiteData->setting('map', 'https://maps.google.com/maps?q=La%20Vida%20Belize&z=14&output=embed') }}"></iframe>
</div>
</aside>
<form class="inquiry-card" id="contactForm" method="post" action="{{ route('contactPost') }}">
@csrf
<input type="hidden" name="_form_ts" value="{{ \App\Services\Spam\Checks\TimeTrapCheck::generateToken() }}">
<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">
<label for="website">{{ $siteContent->text($data ?? null, 'content_022') }}</label>
<input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
</div>
@if(session('success'))
<p class="prose">{{ session('success') }}</p>
@endif
@if(session('danger'))
<p class="prose">{{ session('danger') }}</p>
@endif
<div class="inquiry-grid">
<div class="field">
<label for="contactName">{{ $siteContent->text($data ?? null, 'content_023') }}</label>
<input id="contactName" name="name" type="text" autocomplete="name" value="{{ old('name') }}" required>
</div>
<div class="field">
<label for="contactEmail">{{ $siteContent->text($data ?? null, 'content_024') }}</label>
<input id="contactEmail" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required>
</div>
<div class="field field-full">
<label for="contactPhone">{{ $siteContent->text($data ?? null, 'content_025') }}</label>
<input id="contactPhone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}" required>
</div>
<div class="field field-full">
<label for="contactMessage">{{ $siteContent->text($data ?? null, 'content_026') }}</label>
<textarea id="contactMessage" name="message" rows="4" required placeholder="{{ $siteContent->text($data ?? null, 'content_027') }}">{{ old('message') }}</textarea>
</div>
</div>
<button class="inquiry-submit" type="submit">{{ $siteContent->text($data ?? null, 'content_028') }}</button>
</form>
</div>
</div>
</section>
</main>
@endsection
