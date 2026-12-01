<div class="row mt-2"><div class="col-md-12 alert alert-info"><strong>Branding &amp; assets</strong><small class="d-block">Site identity: favicon, header logo, owner / domain info, and the cache-busting asset version.</small></div></div>

<h5 class="text-warning mt-3">Favicon &amp; header logo</h5>

<div class="row">
	<div class="col-md-3"><strong>Favicon</strong></div>
	<div class="col-md-9">
		<div class="form-group">

			<input id="favicon" data-media-scope="branding" class="form-control" name="favicon" type="file" accept="image/x-icon,image/png,image/jpeg,image/webp,image/gif,image/svg+xml">
			<small class="form-text text-muted"><strong>Browser-tab icon.</strong> Use a square PNG, ICO or SVG image. This controls the icon on website and admin browser tabs.</small>
			@if(ModelHelper::getDataFromSetting('favicon'))
				<div class="mt-2"><img src="{{ asset(ModelHelper::getDataFromSetting('favicon')) }}" width="64" style="border:1px solid #e2e8f0;border-radius:6px;padding:4px;background:#fff;" /></div>
				<input type="hidden" name="old_favicon" value="{{ModelHelper::getDataFromSetting('favicon')}} ">
			@endif

		</div>
	</div>
</div>

<div class="row">
	<div class="col-md-3"><strong>Header logo</strong></div>
	<div class="col-md-9">
		<div class="form-group">

			<input id="header_logo" data-media-scope="branding" class="form-control" name="header_logo" type="file" accept="image/png,image/jpeg,image/svg+xml,image/webp,image/gif">
			<small class="form-text text-muted">Logo shown in the website header and admin header. The footer also uses it when no separate footer logo is set. PNG or WebP with a transparent background works well.</small>
			@if(ModelHelper::getDataFromSetting('header_logo'))
				<div class="mt-2"><img src="{{ asset(ModelHelper::getDataFromSetting('header_logo')) }}" width="200" style="border:1px solid #e2e8f0;border-radius:6px;padding:6px;background:#fff;" /></div>
			<input type="hidden" name="old_header_logo" value="{{ModelHelper::getDataFromSetting('header_logo')}} ">

			@endif
		</div>
	</div>
</div>

<div class="form-group mt-3"><label for="footer_logo">Footer logo (optional)</label>
<input id="footer_logo" name="footer_logo" type="file" data-media-scope="branding" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml">
<small class="text-muted">Upload a separate footer logo, or keep using the header logo.</small>
@if(ModelHelper::getDataFromSetting('footer_logo'))
<div class="mt-2"><img alt="Current footer logo" src="{{ asset(ModelHelper::getDataFromSetting('footer_logo')) }}" width="160" style="max-height:130px;object-fit:contain"></div>
<input type="hidden" name="old_footer_logo" value="{{ ModelHelper::getDataFromSetting('footer_logo') }}">
<label class="mt-2"><input type="checkbox" name="remove_footer_logo" value="1"> Use the header logo in the footer</label>
@else
<p class="text-muted mt-2">The footer currently inherits the header logo.</p>
@endif
</div>
<h5 class="text-warning mt-4">Owner &amp; brand</h5>

<div class="row">
	<div class="col-md-3"><strong>Website / brand name</strong></div>
	<div class="col-md-9">
		<div class="form-group">

			<input class="form-control" name="website" placeholder="La Vida Belize" value="{{ ModelHelper::getDataFromSetting('website') }}">
			<small class="form-text text-muted">Public brand name used for logo descriptions, page titles and email signatures.</small>
		</div>
	</div>
</div>
<div class="row">
	<div class="col-md-3"><strong>Owner name</strong></div>
	<div class="col-md-9">
		<div class="form-group">

			<input class="form-control" name="owner_name" placeholder="Owner Name" value="{{ ModelHelper::getDataFromSetting('owner_name') }}">
			<small class="form-text text-muted">Property owner's full name. Used in welcome emails and the "About" footer.</small>
		</div>
	</div>
</div>

<h5 class="text-warning mt-4">Cache busting</h5>

<div class="row">
	<div class="col-md-3"><strong>Asset version</strong></div>
	<div class="col-md-9">
		<div class="form-group">
			<input type="text" class="form-control" name="version_css_js" value="{{ ModelHelper::getDataFromSetting('version_css_js') }}" placeholder="2026.05.04">
			<small class="form-text text-muted">Cache-busting query string appended to CSS/JS asset URLs sitewide. Bump this when you deploy new asset versions to force visitor browsers to re-download them.</small>
		</div>
	</div>
</div>

<details class="card mt-4"><summary class="card-header">Analytics and developer code</summary><div class="card-body"><p class="text-muted">Paste developer-supplied snippets here. Head snippets render inside the document head; footer and chat snippets render before the closing body tag.</p>
@foreach(['google-analytics'=>'Google Analytics','google-tag-master'=>'Google Tag Manager','facebook-pixel-code'=>'Facebook pixel','common-header-data'=>'Shared head code','common-footer-data'=>'Shared footer code','chat-bot'=>'Chat widget code'] as $codeKey=>$codeLabel)
<div class="form-group"><label for="setting-{{ $codeKey }}">{{ $codeLabel }}</label><textarea id="setting-{{ $codeKey }}" name="{{ $codeKey }}" class="form-control" rows="4">{{ old($codeKey,ModelHelper::getDataFromSetting($codeKey)) }}</textarea></div>
@endforeach
</div></details>
