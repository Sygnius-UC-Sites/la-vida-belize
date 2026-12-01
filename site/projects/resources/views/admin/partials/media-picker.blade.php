@php
    $mediaArea = request()->segment(2);
    $mediaRecord = request()->segment(3);
    $mediaPrefix = ['cms'=>'cms', 'properties'=>'property', 'attractions'=>'attraction',
        'attraction-categories'=>'attraction-category', 'locations'=>'location', 'testimonials'=>'testimonial', 'our-teams'=>'our-team',
        'pms_properties'=>'pms-property', 'pms_rooms'=>'pms-room'][$mediaArea] ?? null;
    $mediaContext = $mediaArea === 'setting' ? 'assets' : ($mediaPrefix && ctype_digit((string)$mediaRecord) ? $mediaPrefix.'-'.$mediaRecord : 'new');
@endphp
<div id="admin-media-config" data-context="{{ $mediaContext }}" data-endpoint="{{ route('admin.media-library.index') }}" data-token="{{ csrf_token() }}" hidden></div>
<link rel="stylesheet" href="{{ asset('css/admin-media-library.css') }}?v={{ @filemtime(public_path('css/admin-media-library.css')) }}">
<script src="{{ asset('js/admin-media-library.js') }}?v={{ @filemtime(public_path('js/admin-media-library.js')) }}" defer></script>
<script src="{{ asset('js/admin-media-editor.js') }}?v={{ @filemtime(public_path('js/admin-media-editor.js')) }}" defer></script>
