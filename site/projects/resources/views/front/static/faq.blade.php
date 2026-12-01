@extends('front.layouts.brad')

@php $siteContent = app(\App\Services\SiteContent::class); @endphp

@section('title', optional($data ?? null)->meta_title ?: 'FAQs — La Vida Belize')
@section('description', optional($data ?? null)->meta_description ?: 'Booking, pets, amenities and stay details for La Vida Belize.')
@section('body-class', 'page')

@section('content')
<main>
<section class="page-hero"><img alt="" src="{{ $siteContent->image($data ?? null, 'content_001') }}" width="1600" height="900"><div class="wrap"><div class="eyebrow">{{ $siteContent->text($data ?? null, 'content_002') }}</div><h1>{!! $siteContent->html($data ?? null, 'page_heading') !!}</h1></div></section>
<section class="page-copy"><div class="wrap">
@foreach(app(\App\Services\WebsiteData::class)->faqs() as $faq)
<article class="faq-item"><h2>{{ $faq->question }}</h2><div>{!! strip_tags((string) $faq->answer, '<p><br><strong><b><em><i><a><ul><ol><li>') !!}</div></article>
@endforeach
</div></section>
</main>
@endsection
