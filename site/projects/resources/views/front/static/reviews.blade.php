@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'Guest Reviews — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Guest stories from stays at La Vida Belize.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero"><img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900"><div class="wrap"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div></section>
<section class="page-copy"><div class="wrap"><div class="quote-list">
@php $websiteData = app(\App\Services\WebsiteData::class); @endphp
@foreach($websiteData->reviews() as $review)
<article class="quote-card">@if($review->image)<img class="review-portrait" src="{{ $websiteData->media($review->image) }}" alt="{{ $review->name }}" width="48" height="48">@endif<blockquote>{{ $review->message }}</blockquote><strong>{{ $review->name }}</strong><small> {{ $websiteData->reviewMeta($review) }}</small>@if($websiteData->reviewScore($review)!==null)<div class="stars" aria-label="{{ $websiteData->reviewScoreLabel($review) }}">{{ $websiteData->reviewStars($review) }}</div>@endif</article>
@endforeach
</div></div></section>
</main>
@endsection
