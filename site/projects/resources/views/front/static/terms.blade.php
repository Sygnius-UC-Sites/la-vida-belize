@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'Terms — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Website terms and conditions for La Vida Belize.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-copy legal"><div class="wrap">
<div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_001') }}</div>
<h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1>
<p>{{ $siteContent->text($data ?? null, 'content_002') }}</p>
<h2>{{ $siteContent->text($data ?? null, 'content_003') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_004') }}</p>
<h2>{{ $siteContent->text($data ?? null, 'content_005') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_006') }}</p>
<h2>{{ $siteContent->text($data ?? null, 'content_007') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_008') }}</p>
<h2>{{ $siteContent->text($data ?? null, 'content_009') }}</h2>
<p>{{ $siteContent->text($data ?? null, 'content_010') }}</p>
</div></section>
</main>
@endsection
