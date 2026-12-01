@extends('admin.layouts')
@section('title', 'Media Library')
@section('content')
@parent
<section class="media-page-intro" data-media-library-page>
<h1>Media Centre</h1>
<p>Browse images by website area, see where they appear, and open the right editor to make a change. Old images remain available in Unused and Legacy.</p>
<p>Logos are managed in <a href="{{ url('admin/setting') }}?tab=branding">General Settings → Branding</a>.</p>
<button type="button" class="media-choose" data-open-media-manager>Browse and manage images</button>
</section>
@endsection
