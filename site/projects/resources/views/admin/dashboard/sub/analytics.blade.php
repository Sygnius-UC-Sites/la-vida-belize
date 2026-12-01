@php
  $analyticsSettings = app(\App\Services\WebsiteData::class)->settings();
  $analyticsValue = fn($key, $default = '') => old($key, $analyticsSettings[$key] ?? $default);
  $analyticsLive = in_array(strtolower(request()->getHost()), \App\Services\AnalyticsTracking::LIVE_HOSTS, true);
@endphp
<div id="analytics-settings">
  <h4>Analytics &amp; Tracking</h4>
  <p>Use Save below to apply changes immediately. Production IDs can be stored here on staging; delivery activates only on <strong>lavidabelize.com</strong> and <strong>www.lavidabelize.com</strong>.</p>
  <div class="alert {{ $analyticsLive ? 'alert-info' : 'alert-warning' }}">{{ $analyticsLive ? 'Live host: enabled, configured providers may collect events.' : 'Preview host: provider scripts, pixels and collection are blocked. DataLayer events remain available locally for inspection.' }}</div>
  @foreach(['analytics_enabled'=>'Enable tracking', 'analytics_datalayer_enabled'=>'Enable automatic DataLayer events'] as $key=>$label)
  <div class="form-group"><label for="{{ $key }}">{{ $label }}</label>
    <select id="{{ $key }}" name="{{ $key }}" class="form-control analytics-setting" style="max-width:400px">
      <option value="0" @selected($analyticsValue($key, '0') === '0')>Disabled</option>
      <option value="1" @selected($analyticsValue($key, '0') === '1')>Enabled</option>
    </select>
  </div>
  @endforeach
  <p class="text-muted">Events include page and property views, successful availability searches, gallery interactions, booking and contact clicks, accepted enquiries, checkout and verified purchases. Guest contact details, messages, payment tokens and URL queries are excluded.</p>
  @foreach(['gtm'=>['Google Tag Manager','GTM-XXXXXXX'], 'ga4'=>['Google Analytics 4','G-XXXXXXXXXX'], 'meta'=>['Meta Pixel','Numeric Pixel ID']] as $provider=>$labels)
  @php
    $idKey = 'analytics_'.$provider.'_id';
    $enabledKey = 'analytics_'.$provider.'_enabled';
    $ownerKey = 'analytics_'.$provider.'_owner';
  @endphp
  <div class="card card-outline card-secondary"><div class="card-body">
    <h5>{{ $labels[0] }}</h5>
    <div class="form-group"><label for="{{ $idKey }}">{{ $labels[0] }} ID</label>
      <input type="text" id="{{ $idKey }}" name="{{ $idKey }}" value="{{ $analyticsValue($idKey) }}" placeholder="{{ $labels[1] }}" class="form-control analytics-setting" autocomplete="off" style="max-width:400px">
      <small class="form-text text-muted analytics-configuration-status">{{ trim((string) $analyticsValue($idKey)) === '' ? 'Unconfigured — enter a verified ID to activate this provider.' : 'ID saved. Activation follows the enabled and delivery settings below.' }}</small>
    </div>
    <div class="form-group"><label for="{{ $enabledKey }}">{{ $labels[0] }} enabled</label>
      <select id="{{ $enabledKey }}" name="{{ $enabledKey }}" class="form-control analytics-setting" style="max-width:400px">
        <option value="0" @selected($analyticsValue($enabledKey, '0') === '0')>Disabled</option>
        <option value="1" @selected($analyticsValue($enabledKey, '0') === '1')>Enabled</option>
      </select>
    </div>
    @if($provider !== 'gtm')
    <div class="form-group"><label for="{{ $ownerKey }}">Delivery owner</label>
      <select id="{{ $ownerKey }}" name="{{ $ownerKey }}" class="form-control analytics-setting" style="max-width:400px">
        <option value="website" @selected($analyticsValue($ownerKey, 'website') === 'website')>Website directly</option>
        <option value="gtm" @selected($analyticsValue($ownerKey, 'website') === 'gtm')>Google Tag Manager</option>
      </select>
      <small class="form-text text-muted">When Google Tag Manager owns delivery, the website never installs this provider separately. Manage its tags and enabled state in the published GTM container; this switch controls direct website delivery only. Keep one delivery owner per provider to avoid duplicate page views and conversions.</small>
    </div>
    @else
    <p class="text-muted">GTM tags must use the site's DataLayer events. Provider IDs stored above do not automatically create or change tags in the GTM container.</p>
    @endif
  </div></div>
  @endforeach
  <details class="card"><summary class="card-header">Legacy analytics snippets (retained for migration)</summary><div class="card-body">
    <p>These saved snippets are inactive. Use the verified IDs above to prevent duplicate providers. Analytics blocks in shared or page-specific custom code are also suppressed; keep unrelated code in separate script blocks.</p>
    @foreach(['google-analytics'=>'Legacy Google Analytics', 'google-tag-master'=>'Legacy Google Tag Manager', 'facebook-pixel-code'=>'Legacy Meta Pixel'] as $key=>$label)
    <div class="form-group"><label for="setting-{{ $key }}">{{ $label }}</label><textarea id="setting-{{ $key }}" name="{{ $key }}" class="form-control analytics-setting" rows="4">{{ $analyticsValue($key) }}</textarea></div>
    @endforeach
  </div></details>
</div>
