@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'About Us — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'About La Vida Belize, a small beachfront retreat in Placencia.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero"><img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900"><div class="wrap"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div></section>
<section class="page-copy"><div class="wrap">
<div class="split-block">
<div class="prose">
<p>{{ $siteContent->text($data ?? null, 'content_003') }}</p>
<p>{{ $siteContent->text($data ?? null, 'content_004') }}</p>
<p>{{ $siteContent->text($data ?? null, 'content_005') }}</p>
<p>{{ $siteContent->text($data ?? null, 'content_006') }}</p>
<a class="button primary" href="{{ $siteContent->link($data ?? null, 'content_007') }}">{{ $siteContent->text($data ?? null, 'content_008') }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
</div>
<img alt="{{ $siteContent->text($data ?? null, 'content_009') }}" src="{{ $siteContent->image($data ?? null, 'content_010') }}" width="1000" height="800">
</div>
</div></section>
</main>
@endsection
