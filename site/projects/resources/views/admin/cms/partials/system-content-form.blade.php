@php $contentService=app(\App\Services\SiteContent::class); $systemLabels=$contentService->systemLabels($data); @endphp
<div class="alert alert-info">This page is part of the booking workflow. The fields below control its live metadata and supported labels. Reservation amounts, dates, payment controls and confirmation details come from the booking record.</div>
@if($data->templete === 'booking')<p class="text-muted">The public booking list appears at <a href="{{ url('/stays') }}" target="_blank" rel="noopener">/stays</a>. The /booking address redirects there.</p>@endif
<div class="row">
<div class="form-group col-md-6"><label for="name">{{ in_array($data->templete,['booking','magic-link-expired']) ? 'Internal page name' : 'Page heading' }}</label><input id="name" name="name" class="form-control" value="{{ old('name',$data->name) }}" required>@if($data->templete==='booking-confirmed')<small class="text-muted">Shown when no booking is supplied. With a booking, the heading includes the guest's name.</small>@endif</div>
<input type="hidden" name="seo_url" value="{{ $data->seo_url }}"><input type="hidden" name="templete" value="{{ $data->templete }}">
<div class="form-group col-md-6"><label for="publish">Publication</label><select id="publish" name="publish" class="form-control"><option value="published" @selected(old('publish',$data->publish)==='published')>Published — updates on Save</option><option value="draft" @selected(old('publish',$data->publish)!=='published')>Draft — hidden from visitors</option></select></div>
@foreach(['meta_title'=>'Search title','meta_description'=>'Search description','meta_keywords'=>'Search keywords'] as $key=>$label)
<div class="form-group col-md-12"><label for="{{ $key }}">{{ $label }}</label><textarea id="{{ $key }}" name="{{ $key }}" class="form-control" rows="{{ $key==='meta_description' ? 3 : 1 }}">{{ old($key,$data->$key) }}</textarea></div>
@endforeach
@if(in_array($data->templete,['payment-success','payment-failed','magic-link-expired','booking-confirmed','booking-request-received']))
<div class="form-group col-md-12"><label for="description">{{ $data->templete==='booking-confirmed' ? 'Empty-state message' : 'Page message' }}</label><textarea id="description" name="description" class="form-control" rows="4">{{ old('description',$data->description) }}</textarea></div>
@endif
@if($data->templete==='booking')
<div class="form-group col-md-12"><label for="inner_banner_image">Booking list banner image</label><input id="inner_banner_image" name="inner_banner_image" class="form-control" data-media-path value="{{ old('inner_banner_image',$data->inner_banner_image) }}"></div>
<div class="form-group col-md-6"><label for="fw_banner_title">Booking list page heading</label><input id="fw_banner_title" name="fw_banner_title" class="form-control" value="{{ old('fw_banner_title',$data->fw_banner_title) }}"></div>
<div class="form-group col-md-6"><label for="retreats_eyebrow">Booking list eyebrow</label><input id="retreats_eyebrow" name="retreats_eyebrow" class="form-control" value="{{ old('retreats_eyebrow',$data->retreats_eyebrow) }}"></div>
@endif
</div>
@if($systemLabels)<h5>Page text and labels</h5><p class="text-muted">Edit the wording around reservation and payment details. Some labels appear only when their related booking state or payment option is present.</p><div class="row">
@foreach($systemLabels as $key=>$field)
<div class="form-group col-md-{{ $field['type']==='html' ? '12' : '6' }}"><label for="system-label-{{ $key }}">{{ $field['label'] }}</label><textarea id="system-label-{{ $key }}" name="system_labels[{{ $key }}]" class="form-control" rows="{{ $field['type']==='html' ? 3 : 1 }}">{{ old('system_labels.'.$key,Helper::label($data,$key,$field['default'])) }}</textarea></div>
@endforeach
</div>@endif
@if($data->templete!=='booking')
<details class="card mt-3"><summary class="card-header">Page code and structured data</summary><div class="card-body">
@foreach(['header_section'=>'Page head code','seo_section'=>'Structured data / SEO code','footer_section'=>'Page footer code'] as $key=>$label)
<div class="form-group"><label for="system-code-{{ $key }}">{{ $label }}</label><textarea id="system-code-{{ $key }}" name="{{ $key }}" rows="4" class="form-control">{{ old($key,$data->$key) }}</textarea></div>
@endforeach
</div></details>
@endif
