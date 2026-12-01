@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'The Experience — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Beach, pier, pools, kayaks and a private Caribbean retreat in Placencia.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero"><img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900"><div class="wrap"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div></section>
<section class="page-copy"><div class="wrap">
<div class="split-block">
<div class="prose">
<div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_003') }}</div>
<h2>{{ $siteContent->text($data ?? null, 'content_004') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_005') }}</p>
<p>{{ $siteContent->text($data ?? null, 'content_006') }}</p>
</div>
<img alt="{{ $siteContent->text($data ?? null, 'content_007') }}" src="{{ $siteContent->image($data ?? null, 'content_008') }}" width="1000" height="800">
</div>
<div class="amenity-list">
<div class="amenity-card"><span class="eyebrow">{{ $siteContent->text($data ?? null, 'content_009') }}</span><h3>{{ $siteContent->text($data ?? null, 'content_010') }}</h3><p>{{ $siteContent->text($data ?? null, 'content_011') }}</p></div>
<div class="amenity-card"><span class="eyebrow">{{ $siteContent->text($data ?? null, 'content_012') }}</span><h3>{{ $siteContent->text($data ?? null, 'content_013') }}</h3><p>{{ $siteContent->text($data ?? null, 'content_014') }}</p></div>
<div class="amenity-card"><span class="eyebrow">{{ $siteContent->text($data ?? null, 'content_015') }}</span><h3>{{ $siteContent->text($data ?? null, 'content_016') }}</h3><p>{{ $siteContent->text($data ?? null, 'content_017') }}</p></div>
<div class="amenity-card"><span class="eyebrow">{{ $siteContent->text($data ?? null, 'content_018') }}</span><h3>{{ $siteContent->text($data ?? null, 'content_019') }}</h3><p>{{ $siteContent->text($data ?? null, 'content_020') }}</p></div>
</div>
<div class="split-block">
<img alt="{{ $siteContent->text($data ?? null, 'content_021') }}" src="{{ $siteContent->image($data ?? null, 'content_022') }}" width="1000" height="800">
<div class="prose">
<div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_023') }}</div>
<h2>{{ $siteContent->text($data ?? null, 'content_024') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_025') }}</p>
<p>{{ $siteContent->text($data ?? null, 'content_026') }}</p>
<a class="button primary" href="{{ url('/') }}#booking">{{ $siteContent->text($data ?? null, 'content_027') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
</div>
</div>
</div></section>
</main>
@endsection
