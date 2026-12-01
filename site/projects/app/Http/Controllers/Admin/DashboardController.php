<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\BasicSetting;
use App\Helper\Upload;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\CommonExport;
use Hash;
use Auth;
use Helper;
use DB;
use App\Models\User;

class DashboardController extends Controller
{
    /**
     * Phase 12 — keys that the catch-all admin/setting form is allowed to save.
     * Audit reference: docs/superpowers/plans/2026-05-03-settings-whitelist.md (Task 4 table).
     *
     * NOT included here (managed by their own dedicated controllers):
     *   - installment_*, tax_applies_to_*, discount_applies_to_*  → PaymentSettingsController
     *   - rental_agreement_*                                       → RentalAgreementSettingsController
     *   - checkin_default_*, checkout_default_*, *_email_send_day,
     *     welcome_default_*                                        → StayCommunicationsSettingsController
     *   - stripe_*, paypal_*, square_*, AUTHORIZED_*,
     *     authorize_*, enabled_payment_gateways                    → PaymentGatewaysSettingsController
     *
     * Conservative bias: AMBIGUOUS keys (admin-form-only with no live readers in
     * code) are included anyway — better to keep saves working than to silently
     * drop a value the admin still expects to persist.
     */
    private const MANAGED_KEYS = [
        // Mail / SMTP (read at boot by AppServiceProvider via MailHelper::mailsendbydbdata)
        'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass',
        'email_encryption', 'mail_from', 'mail_from_name',
        'mailer_admin_name', 'mail_footer',

        // Phase 13C — captcha keys removed (g_captcha_enabled, google_captcha_site_key,
        // google_captcha_secret_key) along with the captcha verification logic in PageController.

        // Phase 13B — primary admin email; fallback for any empty per-event override below.
        'admin_email_primary',

        // Email-routing addresses (controllers route mail to these)
        'contact_us_receiving_mail', 'booking_receiving_mail', 'cancel_receiving_mail',
        'rental_aggrement_receiving_mail', 'welcome_package_receiving_mail',
        'review_receiving_mail', 'newsletter_receiving_mail', 'payment_receiving_mail',
        'reminder_package_receiving_mail',
        'new_order_receiving_mail', 'new_user_receiving_mail',  // form-saved; reader-orphan but harmless

        // Footer / branding (rendered in front layouts)
        'address', 'email', 'mobile', 'mobile1', 'mobile2',
        'website', 'whatsapp_number', 'whatsapp',
        'copyright', 'favicon', 'header_logo', 'footer_logo', 'footer-image',
        'default_header_image', 'booking_window_months',
        'footer_brand_sub', 'footer_brand_tagline', 'owner_name', 'owner_image',
        'announcement_text', 'header_cta_label', 'footer_discover_heading',
        'footer_stay_heading', 'footer_contact_heading', 'footer_discover_links',
        'footer_stay_links', 'footer_privacy_label', 'footer_terms_label', 'mobile_booking_label',
        'booking_checkin_prompt', 'booking_checkout_prompt', 'booking_clear_label', 'booking_hint',
        'booking_adults_label', 'booking_adults_note', 'booking_children_label', 'booking_children_note',
        'booking_close_label', 'booking_guest_singular', 'booking_guest_plural',
        'property_card_from_label', 'property_card_up_to_label',
        'property_card_guest_singular', 'property_card_guest_plural',
        'property_card_bed_singular', 'property_card_bed_plural',
        'property_card_bath_singular', 'property_card_bath_plural', 'property_card_night_label',
        'header_cta_url', 'mobile_booking_url',
        'navigation_open_label', 'navigation_close_label', 'gallery_close_label',
        'gallery_previous_label', 'gallery_next_label', 'gallery_image_alt',
        'booking_date_dialog_label', 'booking_previous_month_label', 'booking_next_month_label',
        'booking_guest_dialog_label', 'booking_remove_adult_label', 'booking_add_adult_label',
        'booking_remove_child_label', 'booking_add_child_label', 'back_top_label',
        'booking_capacity_message', 'group_email_greeting', 'group_email_intro', 'group_email_subject',
        'email_checkin_label', 'email_checkout_label', 'email_guests_label',
        'email_adults_unit', 'email_children_unit', 'review_score_label',
        'property_card_photo_label', 'booking_pets_label', 'booking_pets_note',
        'booking_pet_singular', 'booking_pet_plural', 'booking_remove_pet_label', 'booking_add_pet_label',

        // Social links (header/footer + admin form)
        'facebook', 'facebook_url', 'instagram', 'instagram_url',
        'twitter', 'youtube', 'linkedin', 'pinterest', 'telegram', 'skype',

        // Analytics / tracking widgets (rendered in front layouts head)
        'google-analytics', 'google-tag-master', 'facebook-pixel-code',
        'analytics_enabled', 'analytics_datalayer_enabled', 'analytics_ga4_enabled', 'analytics_ga4_id', 'analytics_ga4_owner',
        'analytics_meta_enabled', 'analytics_meta_id', 'analytics_meta_owner', 'analytics_gtm_enabled', 'analytics_gtm_id',
        'elfsight-reviews-widget', 'chat-bot',

        // Nav (front layouts header reads basic_settings.nav_menu JSON)
        'nav_menu',

        // Phase 13C — installment fields (second_*, third_*, payment_interval) deleted from form.
        // Active gateway selector (which_payment_gateway) and blocked_email also dropped.
        // Installments are now managed exclusively by PaymentSettingsController.
        // Currency moved to PaymentSettings ('payment_currency' is in PaymentSettingsController::MANAGED_KEYS).
        // Guest-email schedule (welcome_package_send_day, review_send_day, checkin_email_send_day,
        // checkout_email_send_day) is owned by StayCommunicationsSettingsController — not here.

        // CMS-content text fields (admin form has them; some render conditionally on specific pages)
        'about', 'airbnb_booking_url', 'map',
        'attraction-heading-text', 'attraction-subheading-text',
        'common-footer-data', 'common-header-data',
        'event-heading-text',
        'faq-heading-text', 'faq-subheading-text',
        'property-heading-text', 'property-subheading-text',
        'testimonial-heading-text', 'testimonial-subheading-text',
        'header-top', 'home_video', 'home-video-text',

        // Cancellation policy templates (legacy, no current reader, kept conservatively)
        'cancellation_template_firm', 'cancellation_template_flexible',
        'cancellation_template_moderate', 'cancellation_template_strict',
        'cancellation_template_super_strict',

        // Misc admin form fields (no current reader; conservative keep)
        'auction', 'direct_buyer', 'wholesale_buyer', 'open-office', 'pop-up',
        'version_css_js',

        // PMS API credentials (managed via the PMS settings tab)
        'guesty_api_key', 'guesty_client_id',
        'hostfully_api_key', 'hostfully_agency_uid',
        'hostaway_api_key', 'hostaway_account_id',
        'lodgify_api_key',
        'webhook_base_url', 'lodgify_webhook_token',
        'pms_webhooks_registered_at',
    ];

    /** Phase 12 — file fields handled specially (Upload helpers replace the value with the upload path). */
    private const FILE_KEYS = ['favicon', 'footer-image', 'header_logo', 'footer_logo', 'owner_image', 'home_video', 'default_header_image'];

    /** Phase 13B — per-event mail inboxes that fall back to admin_email_primary when blank. */
    private const MAIL_OVERRIDE_KEYS = [
        'contact_us_receiving_mail', 'newsletter_receiving_mail',
        'booking_receiving_mail', 'payment_receiving_mail',
        'rental_aggrement_receiving_mail', 'welcome_package_receiving_mail',
        'reminder_package_receiving_mail', 'review_receiving_mail',
        'cancel_receiving_mail',
    ];

    public function exportData($model)
    {
        return Excel::download(new CommonExport($model), $model . '-' . date('d-m-y-H-I-s') . '.csv', \Maatwebsite\Excel\Excel::CSV);
    }

    function multipleDelete(Request $request, $model)
    {
        foreach ($request->id as $id) {
            if ($model == "testimonials") {
                $data = \App\Models\Testimonial::find($id);
                if ($data) {
                    $data->delete();
                }
            }
            if ($model == "faqs") {
                $data = \App\Models\Faq::find($id);
                if ($data) {
                    $data->delete();
                }
            }
            if ($model == "contact-us-enquiries") {
                $data = \App\Models\ContactusRequest::find($id);
                if ($data) {
                    $data->delete();
                }
            }
        }
    }

    function index()
    {
        return redirect('admin/properties');
        // return view("admin.dashboard.index");
    }

    function mediasDelete(Request $request)
    {
        // Legacy delete links must pass the same usage check as the picker.
        $library = app(\App\Services\Media\MediaLibrary::class);
        $asset = $library->register('uploads/uploads/' . basename((string) $request->input('file')));
        if (!$asset) {
            return redirect()->back()->with('danger', 'Image unavailable. Open the Media Library to manage images.');
        }
        try {
            $result = $library->delete($asset);
            if (!$result['deleted']) {
                return redirect()->back()->with('danger', 'This image is still in use and cannot be deleted.');
            }
            return redirect()->back()->with('success', 'Unused image deleted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->with('danger', 'This image is still in use and cannot be deleted.');
        }
    }

    function newFileUploads(Request $request)
    {
        if ($request->file("file")) {
            foreach ($request->file("file") as $key1 => $image) {
                if ($request->file("file")[$key1]) {
                    Upload::fileUpload($request->file("file")[$key1]);
                }
            }
        }
        return redirect()->back();
    }

    /**
     * Inline image upload for JSON-editor `image` fields (e.g. Better-than-Airbnb icons).
     * Returns JSON {url, path}. `path` is a relative, asset()-friendly path stored in the JSON.
     */
    function jeUpload(Request $request)
    {
        $request->validate(['file' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:5120']);
        $library = app(\App\Services\Media\MediaLibrary::class);
        $asset = $library->upload($request->file('file'));
        return response()->json(['url' => asset($asset->path), 'path' => $asset->path, 'id' => $asset->id]);
    }

    function mediaCenter()
    {
        return redirect('/admin/cms')->with('success', 'Choose an image directly from its page editor using Choose from Media Library.');
    }

    function setting()
    {
        return view("admin.dashboard.setting");
    }

    function settingPost(Request $request)
    {
        // PMS credential groups — if any key in a group changes, wipe that
        // provider's synced data so stale listings from the old account don't linger.
        $pmsGroups = [
            'guesty'    => ['guesty_api_key', 'guesty_client_id'],
            'hostfully' => ['hostfully_api_key', 'hostfully_agency_uid'],
            'hostaway'  => ['hostaway_api_key', 'hostaway_account_id'],
            'lodgify'   => ['lodgify_api_key'],
        ];
        $allPmsKeys = array_merge(...array_values($pmsGroups));
        $oldValues  = BasicSetting::whereIn('name', $allPmsKeys)->pluck('value', 'name')->toArray();

        // Phase 12 — replace the prior $request->input (no parens, magic accessor)
        // blanket save with a whitelisted loop. Unknown keys are silently
        // dropped + logged at debug level; file uploads still flow through
        // Upload::logouploadData / videoUploadData helpers as before.
        $payload = $request->all();

        // Back-compat: some module views (e.g. the packaged PMS settings tab)
        // name fields `input['key']`, which PHP parses as a nested array under
        // 'input' with quoted keys. The whitelisted loop below would silently
        // drop them ("saved" but nothing written — the bug behind 'new Lodgify
        // key not saving'). Flatten them into the payload, stripping quotes.
        if (isset($payload['input']) && is_array($payload['input'])) {
            foreach ($payload['input'] as $rawKey => $rawVal) {
                $cleanKey = trim(str_replace(["'", '"'], '', (string) $rawKey));
                if ($cleanKey !== '' && !array_key_exists($cleanKey, $payload)) {
                    $payload[$cleanKey] = $rawVal;
                }
            }
            unset($payload['input']);
        }

        // Normalize legacy quoted field names before validating their values.
        foreach (array_keys($payload) as $rawName) {
            if (!is_string($rawName)) continue;
            $name = str_replace("'", '', $rawName);
            if ($name === $rawName) continue;
            if (!array_key_exists($name, $payload)) $payload[$name] = $payload[$rawName];
            unset($payload[$rawName]);
        }
        \Illuminate\Support\Facades\Validator::make($payload, \App\Services\AnalyticsTracking::validationRules() + [
            'header_cta_url' => ['nullable', 'string', 'max:2048', $this->websiteLinkRule()],
            'mobile_booking_url' => ['nullable', 'string', 'max:2048', $this->websiteLinkRule()],
        ])->validate();

        // Phase 13B — fallback: empty per-event mail overrides inherit from admin_email_primary.
        $imageRules = [];
        foreach (['header_logo', 'footer_logo', 'favicon'] as $key) {
            if (($payload[$key] ?? null) instanceof \Illuminate\Http\UploadedFile) {
                $imageRules[$key] = ['file', 'mimes:png,jpg,jpeg,webp,gif,svg,ico', 'max:10240'];
            }
        }
        \Illuminate\Support\Facades\Validator::make($payload, $imageRules)->validate();
        if ($request->boolean('remove_footer_logo') && !$request->hasFile('footer_logo') && !isset($request->attributes->get('media_selections', [])['footer_logo'])) {
            $payload['footer_logo'] = '';
        }

        $primary = isset($payload['admin_email_primary']) ? trim((string) $payload['admin_email_primary']) : '';
        if ($primary !== '') {
            foreach (self::MAIL_OVERRIDE_KEYS as $k) {
                if (!array_key_exists($k, $payload) || trim((string) $payload[$k]) === '') {
                    $payload[$k] = $primary;
                }
            }
        }

        $ignored = [];
        foreach ($payload as $name => $value) {
            if (!is_string($name)) continue;
            // Skip CSRF / method spoofing / file companion fields.
            if (in_array($name, ['_token', '_method'], true)) continue;
            if (str_starts_with($name, 'old_')) continue;

            if (!in_array($name, self::MANAGED_KEYS, true)) {
                $ignored[] = $name;
                continue;
            }

            if (in_array($name, self::FILE_KEYS, true) && $value instanceof \Illuminate\Http\UploadedFile) {
                // File companion field convention: old_<key> holds prior path for cleanup.
                $oldFileKey = "old_" . $name;
                if (!empty($request->$oldFileKey)) {
                    Helper::deleteFile($request->$oldFileKey);
                }
                if ($name === 'home_video') {
                    $value = Upload::videoUploadData($value);
                } elseif (in_array($name, ['header_logo', 'footer_logo', 'favicon', 'footer-image'], true)) {
                    $value = Upload::logouploadData($value);
                } else {
                    $value = Upload::fileUpload($value);
                }
            }

            // Coerce empty string to NULL where appropriate (NULL is canonical absence).
            if (is_string($value) && $value === '') $value = null;

            $data = BasicSetting::where("name", $name)->first();
            if (in_array($name, ['header_logo', 'footer_logo', 'favicon', 'footer-image'], true)) {
                // Retain the branding role after a logo is replaced, so old
                // logos do not reappear among reusable website photographs.
                $this->rememberBrandingImage($data?->value);
                $this->rememberBrandingImage(is_string($value) ? $value : null);
            }
            if ($data) {
                $data->value = $value;
                $data->save();
            } else {
                BasicSetting::create(['name' => $name, "value" => $value]);
            }
        }

        if (!empty($ignored)) {
            \Log::debug('settingPost ignored unknown keys', ['keys' => $ignored]);
        }

        // Detect PMS key changes. What happens to the old provider's synced
        // data is the admin's choice (pms_data_action radio on the PMS
        // settings page): archive (default — export to a JSON snapshot, then
        // clear), delete (clear permanently), or keep (leave as-is).
        $pmsDataAction = in_array($request->input('pms_data_action'), ['archive', 'delete', 'keep'], true)
            ? $request->input('pms_data_action') : 'archive';

        $clearedProviders = [];
        $archivedFiles = [];
        foreach ($pmsGroups as $provider => $keys) {
            foreach ($keys as $key) {
                $newVal = trim((string) ($payload[$key] ?? ''));
                $oldVal = trim((string) ($oldValues[$key] ?? ''));
                if ($newVal !== '' && $newVal !== $oldVal) {
                    if ($pmsDataAction === 'keep') {
                        $clearedProviders[] = ucfirst($provider) . ' (data kept — may show stale listings until re-synced)';
                        break;
                    }
                    $archiveService = app(\App\Services\PmsArchiveService::class);
                    if ($pmsDataAction === 'archive') {
                        $archivedFiles[] = $archiveService->archive($provider);
                    }
                    $archiveService->clear($provider);
                    if ($provider === 'guesty') {
                        \Illuminate\Support\Facades\Cache::forget('guesty_access_token_' . md5($oldVal));
                    }
                    $clearedProviders[] = ucfirst($provider);
                    break;
                }
            }
        }

        $message = 'Settings saved successfully.';
        if (!empty($clearedProviders)) {
            $message .= ' PMS key changed for: ' . implode(', ', $clearedProviders) . '.';
            if (!empty($archivedFiles)) {
                $message .= ' Previous data archived (' . implode(', ', array_filter($archivedFiles)) . ') — download it anytime from PMS Settings & Sync.';
            } elseif ($pmsDataAction === 'delete') {
                $message .= ' Previous data deleted permanently.';
            }
            if ($pmsDataAction !== 'keep') {
                $message .= ' Run a sync to import the new account.';
            }
        }

        if ($request->wantsJson()) return response()->json(['success' => true, 'message' => $message]);
        return redirect()->back()->with('success', $message);
    }

    /**
     * Export everything synced from a PMS provider into a timestamped JSON
     * snapshot under storage/app/pms-archives/ (downloadable from the PMS
     * settings page) before the live rows are cleared.
     */
    private function archivePmsProvider(string $provider): ?string
    {
        $tables = [
            'pms_properties', 'pms_rooms', 'pms_images', 'pms_bookings',
            'pms_calendar', 'pms_rates', 'pms_unavailable_dates',
            'pms_amenity_groups', 'pms_amenity_group_items', 'pms_property_links',
        ];
        $snapshot = [
            'provider'    => $provider,
            'archived_at' => now()->toIso8601String(),
            'tables'      => [],
        ];
        // pms_images has no pms_source column — select via the provider's
        // room/property external ids (must happen before rooms are cleared).
        $roomIds = \Schema::hasTable('pms_rooms')
            ? \DB::table('pms_rooms')->where('pms_source', $provider)->pluck('pms_room_id')->filter()->toArray() : [];
        $propIds = \Schema::hasTable('pms_properties')
            ? \DB::table('pms_properties')->where('pms_source', $provider)->pluck('pms_property_id')->filter()->toArray() : [];

        foreach ($tables as $table) {
            if (!\Schema::hasTable($table)) continue;
            if (\Schema::hasColumn($table, 'pms_source')) {
                $rows = \DB::table($table)->where('pms_source', $provider)->get();
            } elseif ($table === 'pms_images' && ($roomIds || $propIds)) {
                $rows = \DB::table('pms_images')
                    ->where(function ($q) use ($roomIds, $propIds) {
                        if ($roomIds) $q->whereIn('pms_room_id', $roomIds);
                        if ($propIds) $q->orWhereIn('pms_property_id', $propIds);
                    })->get();
            } else {
                continue;
            }
            if ($rows->count()) $snapshot['tables'][$table] = $rows->toArray();
        }
        // Provider-specific raw-data tables (pms_lodgify_*, pms_guesty_data, …).
        foreach (\Schema::getTables() as $t) {
            $tname = is_array($t) ? ($t['name'] ?? '') : ($t->name ?? '');
            if (str_starts_with($tname, 'pms_' . $provider)) {
                $rows = \DB::table($tname)->get();
                if ($rows->count()) $snapshot['tables'][$tname] = $rows->toArray();
            }
        }
        // Which site pages were linked to this provider (pages themselves are kept).
        $snapshot['linked_site_properties'] = \DB::table('properties')
            ->where('pms_source', $provider)->pluck('seo_url')->toArray();

        if (empty($snapshot['tables'])) return null;

        $dir = storage_path('app/pms-archives');
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $file = $provider . '-' . now()->format('Y-m-d-His') . '.json';
        file_put_contents($dir . '/' . $file, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $file;
    }

    /**
     * Remove a provider's synced rows from all live PMS tables. Site pages
     * created via "Publish to site" are kept (they're site content now) but
     * unlinked so the live calendar detaches.
     */
    private function clearPmsProvider(string $provider): void
    {
        // pms_images has no pms_source — clear via room/property ids first.
        if (\Schema::hasTable('pms_images') && \Schema::hasTable('pms_rooms')) {
            $roomIds = \DB::table('pms_rooms')->where('pms_source', $provider)->pluck('pms_room_id')->filter()->toArray();
            $propIds = \Schema::hasTable('pms_properties')
                ? \DB::table('pms_properties')->where('pms_source', $provider)->pluck('pms_property_id')->filter()->toArray() : [];
            if ($roomIds || $propIds) {
                \DB::table('pms_images')->where(function ($q) use ($roomIds, $propIds) {
                    if ($roomIds) $q->whereIn('pms_room_id', $roomIds);
                    if ($propIds) $q->orWhereIn('pms_property_id', $propIds);
                })->delete();
            }
        }
        foreach (['pms_properties', 'pms_rooms', 'pms_bookings',
                  'pms_calendar', 'pms_rates', 'pms_unavailable_dates',
                  'pms_amenity_groups', 'pms_amenity_group_items', 'pms_property_links'] as $table) {
            if (\Schema::hasTable($table) && \Schema::hasColumn($table, 'pms_source')) {
                \DB::table($table)->where('pms_source', $provider)->delete();
            }
        }
        foreach (\Schema::getTables() as $t) {
            $tname = is_array($t) ? ($t['name'] ?? '') : ($t->name ?? '');
            if (str_starts_with($tname, 'pms_' . $provider)) {
                \DB::table($tname)->delete();
            }
        }
        \DB::table('properties')->where('pms_source', $provider)
            ->update(['pms_source' => null, 'pms_room_id' => null]);
    }


    private function rememberBrandingImage(?string $value): void
    {
        if (!$value || !\Schema::hasTable('media_assets')) return;
        $path = app(\App\Services\Media\MediaPath::class)->normalize($value);
        if ($path !== null) {
            \App\Models\MediaAsset::where('path_hash', hash('sha256', $path))->update(['source' => 'branding']);
        }
    }

    private function websiteLinkRule(): \Closure
    {
        return static function ($attribute, $value, $fail): void {
            if ($value === null || $value === '') return;
            if (!is_string($value) || preg_match('/[\x00-\x20\x7F\\\\]/', $value)
                || str_starts_with($value, '//')
                || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) && !preg_match('~^https?://~i', $value))) {
                $fail('Use a website URL, internal path, or page anchor.');
            }
        };
    }

    function changePassword()
    {
        return view("admin.dashboard.changePassword");
    }

    function changePasswordPost(Request $request)
    {
        $password = $request->new_password;
        if (Hash::check($request->old_password, Auth::user()->password)) {
            $user = User::where(["email" => Auth::user()->email])->first();
            $user->password = bcrypt($password);
            $user->save();
            return redirect()->back()->with('success', 'Password updated successfully');
        }
        return redirect()->back()->with('danger', 'Current password is incorrect.');
    }
}
