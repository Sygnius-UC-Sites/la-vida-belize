@php
    $contentService = app(\App\Services\SiteContent::class);
    $contentFields = $contentService->fields($data);
    $groups = collect($contentFields)->groupBy(fn ($field) => $field['group'] ?? 'Page content', true);
@endphp
<div class="row">
    <div class="form-group col-md-6"><label for="name">Page name</label><input id="name" name="name" class="form-control" value="{{ old('name', $data->name) }}" required></div>
    <div class="form-group col-md-6"><label for="seo_url">Page URL</label><input id="seo_url" name="seo_url" class="form-control" value="{{ old('seo_url', $data->seo_url) }}" pattern="[A-Za-z0-9_-]+" required></div>
    <input type="hidden" name="templete" value="{{ $data->templete }}">
    <div class="form-group col-md-6"><label for="publish">Publication</label><select id="publish" name="publish" class="form-control"><option value="published" @selected(old('publish',$data->publish)==='published')>Published — updates on Save</option><option value="draft" @selected(old('publish',$data->publish)!=='published')>Draft — hidden from visitors</option></select></div>
    <div class="form-group col-md-12"><label for="meta_title">Search title</label><input id="meta_title" name="meta_title" class="form-control" value="{{ old('meta_title',$data->meta_title) }}"></div>
    <div class="form-group col-md-12"><label for="meta_description">Search description</label><textarea id="meta_description" name="meta_description" class="form-control" rows="2">{{ old('meta_description',$data->meta_description) }}</textarea></div>
    <div class="form-group col-md-12"><label for="meta_keywords">Search keywords</label><input id="meta_keywords" name="meta_keywords" class="form-control" value="{{ old('meta_keywords',$data->meta_keywords) }}"></div>
</div>
<p class="text-muted">These fields match the current page. Save updates a published page immediately. Images can be selected or uploaded through the shared Media Library.</p>
<div class="alert alert-info">
    <a href="{{ url('admin/setting') }}">General Settings</a> controls the shared navigation, logos, contact details and footer.
    @if(in_array($data->templete, ['home','property-list','groups']))<br>Names, listing cards, capacities, rates and photos are edited under <a href="{{ url('admin/properties') }}">Properties</a>. Active listings appear in their configured order; the home page uses the Show on home setting.@endif
    @if(in_array($data->templete, ['home','faq']))<br>Questions and answers are edited under <a href="{{ url('admin/faqs') }}">FAQs</a>.@endif
    @if(in_array($data->templete, ['home','reviews']))<br>Review messages, home-page excerpts, captions and visibility are edited under <a href="{{ url('admin/testimonials') }}">Testimonials / Reviews</a>.@endif
    @if(str_starts_with($data->templete, 'attractions'))<br>Category names and banner images are edited under <a href="{{ url('admin/attraction-categories') }}">Attraction Categories</a>; recommendations are edited under <a href="{{ url('admin/attractions') }}">Attractions</a>. This page editor controls the surrounding page text.@endif
</div>
@foreach($groups as $group => $fields)
<details class="card mb-3" @if($loop->first) open @endif>
    <summary class="card-header" style="cursor:pointer;font-weight:600">{{ $group }}</summary>
    <div class="card-body row">
    @foreach($fields as $key => $field)
        @php
            $inputName = $field['alias'] ?? ('brad_content['.$key.']');
            $oldKey = $field['alias'] ?? ('brad_content.'.$key);
            $value = old($oldKey, $contentService->value($data,$key));
            $type = $field['type'] ?? 'text';
        @endphp
        <div class="form-group col-md-{{ in_array($type,['textarea','html','image']) ? '12' : '6' }} @if($type==='image') site-image-field @endif">
            <label for="content-{{ $key }}">{{ $field['label'] }}</label>
            @if(in_array($type,['textarea','html']))
                <textarea id="content-{{ $key }}" name="{{ $inputName }}" class="form-control" rows="{{ $type==='html' ? 3 : 4 }}">{{ $value }}</textarea>
                @if($type==='html')<small class="text-muted">Use &lt;br&gt; for a line break and &lt;i&gt; or &lt;strong&gt; for emphasis.</small>@endif
            @else
                <input id="content-{{ $key }}" name="{{ $inputName }}" value="{{ $value }}" class="form-control" @if($type==='image') data-media-path @endif>
            @endif
            @if($type==='image')<img @if($value) src="{{ $contentService->image($data,$key) }}" @else hidden @endif alt="Current image preview" style="max-width:240px;max-height:140px;object-fit:contain;margin-top:8px">@endif
            @error($oldKey)<span class="text-danger">{{ $message }}</span>@enderror
        </div>
    @endforeach
    </div>
</details>
@endforeach
<details class="card mb-3"><summary class="card-header" style="cursor:pointer;font-weight:600">Page code and structured data</summary><div class="card-body">
<p class="text-muted">Optional HTML or scripts supplied by your site developer. Head code and structured data render inside the document head; footer code renders before the closing body tag.</p>
@foreach(['header_section'=>'Page head code','seo_section'=>'Structured data / SEO code','footer_section'=>'Page footer code'] as $codeKey=>$codeLabel)
<div class="form-group"><label for="live-code-{{ $codeKey }}">{{ $codeLabel }}</label><textarea id="live-code-{{ $codeKey }}" name="{{ $codeKey }}" class="form-control" rows="4">{{ old($codeKey,$data->$codeKey) }}</textarea></div>
@endforeach
</div></details>
