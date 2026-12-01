<?php

namespace App\Services;

use App\Models\{BookingRequest, Cms, Payment, Property};
use App\Models\Pms\PmsRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One fail-closed policy for every public layout. Never infer live from APP_ENV. */
class AnalyticsTracking
{
    public const LIVE_HOSTS = ['lavidabelize.com', 'www.lavidabelize.com'];
    public const KEYS = ['analytics_enabled', 'analytics_datalayer_enabled', 'analytics_ga4_enabled', 'analytics_ga4_id', 'analytics_ga4_owner', 'analytics_meta_enabled', 'analytics_meta_id', 'analytics_meta_owner', 'analytics_gtm_enabled', 'analytics_gtm_id'];

    public function __construct(private WebsiteData $websiteData) {}

    public static function validationRules(): array
    {
        return [
            'analytics_enabled' => 'sometimes|in:0,1',
            'analytics_datalayer_enabled' => 'sometimes|in:0,1',
            'analytics_ga4_enabled' => 'sometimes|in:0,1',
            'analytics_meta_enabled' => 'sometimes|in:0,1',
            'analytics_gtm_enabled' => 'sometimes|in:0,1',
            'analytics_ga4_owner' => 'sometimes|in:website,gtm',
            'analytics_meta_owner' => 'sometimes|in:website,gtm',
            'analytics_ga4_id' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]+$/', 'max:32'],
            'analytics_gtm_id' => ['nullable', 'string', 'regex:/^GTM-[A-Z0-9]+$/', 'max:32'],
            'analytics_meta_id' => ['nullable', 'string', 'regex:/^[0-9]{5,25}$/'],
        ];
    }

    public function configuration(Request $request): array
    {
        $s = $this->websiteData->settings();
        $enabled = ($s['analytics_enabled'] ?? '0') === '1';
        $live = in_array(strtolower($request->getHost()), self::LIVE_HOSTS, true);
        // SDKs read browser URLs independently of our event schema. Signed links
        // and payment-token pages must never load them, even on the live host.
        $private = ($request->is('booking/*') && !$request->is('booking/checkout/*'))
            || $request->is('pms/booking/*', 'payment/*', 'pms/payment/*', 'check-payment/*', 'venmo-payment/*', 'conatct-us/*', 'review/*')
            || preg_match('/\{[^}]*(token|signature|secret)[^}]*\}/i', $request->route()?->uri() ?? '')
            || !$this->publicQuery($request->query());
        $delivery = $live && !$private;
        $provider = function (string $name, string $pattern) use ($s, $delivery, $enabled): array {
            $id = trim((string) ($s['analytics_'.$name.'_id'] ?? ''));
            $valid = preg_match($pattern, $id) === 1;
            return ['id' => $delivery && $enabled && $valid ? $id : '',
                'enabled' => $delivery && $enabled && $valid && ($s['analytics_'.$name.'_enabled'] ?? '0') === '1',
                'owner' => ($s['analytics_'.$name.'_owner'] ?? 'website') === 'gtm' ? 'gtm' : 'website'];
        };
        return ['enabled' => $enabled, 'live' => $live, 'page_location' => $this->pageLocation($request), 'page_referrer' => $this->referrerOrigin($request),
            'datalayer' => $enabled && ($s['analytics_datalayer_enabled'] ?? '0') === '1',
            'ga4' => $provider('ga4', '/^G-[A-Z0-9]+$/'),
            'meta' => $provider('meta', '/^[0-9]{5,25}$/'),
            'gtm' => $provider('gtm', '/^GTM-[A-Z0-9]+$/')];
    }

    private function publicQuery(array $query): bool
    {
        foreach ($query as $key => $value) {
            if (in_array($key, ['check_in','check_out','checkin','checkout','start_date','end_date'], true) && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) continue;
            if (in_array($key, ['adults','children','child','childs','pets','no_of_pets','property_id'], true) && is_scalar($value) && preg_match('/^\d{1,8}$/', (string) $value)) continue;
            if ($key === 'fees' && is_array($value) && count($value) <= 50 && collect($value)->every(fn ($id) => is_scalar($id) && preg_match('/^\d{1,8}$/', (string) $id))) continue;
            if ($key === 'highlight' && $value === 'widget') continue;
            // Unrecognized/free-text parameters are never given to SDKs, which
            // read document.URL independently of the event fields we send.
            return false;
        }
        return true;
    }

    private function pageLocation(Request $request): string
    {
        return $request->getSchemeAndHttpHost().$this->pagePath($request);
    }

    private function referrerOrigin(Request $request): string
    {
        $url = parse_url((string) $request->headers->get('referer',''));
        if (!is_array($url) || !in_array(strtolower($url['scheme'] ?? ''),['http','https'],true) || !preg_match('/^[a-z0-9.-]+$/i',$url['host'] ?? '')) return '';
        return strtolower($url['scheme']).'://'.strtolower($url['host']);
    }

    private function pagePath(Request $request): string
    {
        $route = $request->route();
        $path = '/'.ltrim($route?->uri() ?? '', '/');
        // Only replace public slugs backed by published website records. Numeric
        // booking/contact IDs and review/payment tokens remain redacted templates.
        foreach (['seo_url','slug'] as $key) {
            $slug = $route?->parameter($key);
            if (!is_string($slug) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,159}$/i', $slug)) continue;
            $known = Cms::where('seo_url',$slug)->where('publish','published')->exists()
                || Property::where('seo_url',$slug)->where('status','true')->exists()
                || PmsRoom::where('seo_url',$slug)->where('status','true')->exists();
            if ($known) $path = str_replace('{'.$key.'}', $slug, $path);
        }
        return $path;
    }

    public function itemId(Property|PmsRoom $property): string
    {
        if ($property instanceof PmsRoom) {
            $source = strtolower((string) $property->pms_source);
            $external = (string) ($property->pms_room_id ?: $property->pms_property_id);
        } else {
            $source = strtolower((string) ($property->pms_source ?: $property->api_pms));
            $linked = $property->pms_room_id ? PmsRoom::whereKey($property->pms_room_id)->when($source !== '', fn($q)=>$q->where('pms_source',$source))->first() : null;
            if ($linked) return $this->itemId($linked);
            $external = (string) $property->api_id;
        }
        if (in_array($source,['hostaway','hostfully','guesty','lodgify'],true) && preg_match('/^[A-Za-z0-9_-]{1,100}$/',$external)) return $source.'-'.$external;
        return ($property instanceof PmsRoom ? 'pms-room-' : 'property-').$property->id;
    }

    private function bookingItemId(BookingRequest $booking): string
    {
        if ($booking->pms_source) {
            $rooms = PmsRoom::where('pms_source',$booking->pms_source);
            $room = $booking->pms_room_id ? (clone $rooms)->where('pms_room_id',$booking->pms_room_id)->first() : null;
            $room ??= (clone $rooms)->whereKey($booking->property_id)->first();
            if ($room) return $this->itemId($room);
            $external = (string) $booking->pms_room_id;
            if (in_array($booking->pms_source,['hostaway','hostfully','guesty','lodgify'],true) && preg_match('/^[A-Za-z0-9_-]{1,100}$/',$external)) return $booking->pms_source.'-'.$external;
            return 'pms-room-'.$booking->property_id;
        }
        $property = Property::find($booking->property_id);
        return $property ? $this->itemId($property) : 'property-'.$booking->property_id;
    }

    /** Strip provider blocks from generic snippets, retaining separate unrelated code.
     * Legacy provider-specific fields are retained in admin for migration, never executed.
     * Conservative block removal also prevents accidental raw snippets bypassing host gates.
     */
    public function customCode(?string $html): string
    {
        return preg_replace_callback('~<(script|noscript|iframe|img|link)\b[^>]*(?:/>|>(?:[\s\S]*?</\1\s*>)?)~i', function ($m) {
            return preg_match('~googletagmanager|google-analytics|googleanalytics|analytics\.google|googleadservices|doubleclick|connect\.facebook|facebook\.com/tr|\bfbq\s*\(|\bgtag\s*\(|\bga\s*\(|GTM-[A-Z0-9]+~i', $m[0]) ? '' : $m[0];
        }, $html ?? '') ?? '';
    }

    public function pageEvents(Request $request, array $context = []): array
    {
        // Route templates omit guest IDs, payment tokens and query strings.
        $path = $this->pagePath($request);
        $events = [['event' => 'page_view', 'page_path' => $path, 'page_location' => $this->pageLocation($request)]];
        $property = $context['property'] ?? $context['data'] ?? null;
        if (($property instanceof Property || $property instanceof \App\Models\Pms\PmsRoom) && $property->exists) {
            $item = ['item_id' => $this->itemId($property), 'item_name' => (string) $property->name, 'item_category' => 'Accommodation'];
            $events[] = ['event' => 'view_item', 'ecommerce' => ['items' => [$item]]];
            $quote = $context['quote'] ?? null;
            if ($quote instanceof \App\Services\Booking\Quote && $quote->valid && (($context['is_checkout'] ?? false) || str_contains($request->path(), 'checkout'))) {
                $currency = strtoupper((string) ($context['checkoutCurrency'] ?? $this->currency()));
                if (!preg_match('/^[A-Z]{3}$/', $currency)) $currency = $this->currency();
                $events[] = ['event' => 'begin_checkout', 'ecommerce' => ['currency' => $currency, 'value' => (float) $quote->total, 'items' => [$item]]];
            }
        }
        foreach ((array) ($request->hasSession() ? $request->session()->pull('analytics_events', []) : []) as $event) $events[] = $event;
        if ($request->hasSession() && $request->is('booking-confirmed','booking-confirmed-instant') && $request->query() === [] && $this->configuration($request)['datalayer']) {
            $bookingId = (string) $request->session()->get('booking_confirmation_id','');
            $pending = (array) $request->session()->get('analytics_pending_purchases',[]);
            if ($bookingId !== '' && isset($pending[$bookingId])) {
                if (DB::table('analytics_purchase_events')->insertOrIgnore(['booking_id'=>(int)$bookingId,'created_at'=>now()])) $events[] = $pending[$bookingId];
                unset($pending[$bookingId]);
                $request->session()->put('analytics_pending_purchases',$pending);
            }
        }
        return $events;
    }

    public function currency(): string
    {
        $currency = strtoupper($this->websiteData->setting('payment_currency', 'USD'));
        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';
    }

    public static function acceptedLead(string $type, ?int $propertyId = null): array
    {
        return array_filter(['event' => 'generate_lead', 'lead_type' => $type, 'property_id' => $propertyId ? (string) $propertyId : null], fn ($v) => $v !== null);
    }

    /** Deduplicate conversion reporting only; each accepted enquiry still follows
     * the existing persistence/email behavior. The session stores a keyed digest,
     * never the submitted PII or message. */
    public function acceptedContactEvent(Request $request): ?array
    {
        $fingerprint = hash_hmac('sha256', json_encode($request->only(['name','email','mobile','message','check_in','check_out','property'])), (string) config('app.key'));
        $recent = array_filter((array) $request->session()->get('analytics_contact_recent', []), fn ($at) => is_numeric($at) && $at > time()-300);
        if (isset($recent[$fingerprint])) return null;
        $recent[$fingerprint] = time();
        $request->session()->put('analytics_contact_recent', array_slice($recent, -50, null, true));
        return self::acceptedLead('contact');
    }

    /** Payment records are written only after gateway verification. A unique server
     * claim spans refreshes, browsers and later instalments; no URL means payment.
     */
    public function queuePurchase(Request $request, BookingRequest $booking, ?Payment $receiptPayment = null): void
    {
        $first = Payment::where('booking_id', $booking->id)->where('status', 'complete')->where('amount', '>', 0)->whereNotNull('tran_id')->where('tran_id', '!=', '')->orderBy('id')->first();
        if (!$first || ($receiptPayment && $first->id !== $receiptPayment->id)
            || !in_array($booking->payment_status, ['paid', 'partially', 'partially-paid', 'partial', 'completed'], true)
            || (float) $booking->total_amount <= 0) return;
        if (!$this->configuration($request)['datalayer']) return;
        if (DB::table('analytics_purchase_events')->where('booking_id',$booking->id)->exists()) return;
        $snapshot = json_decode((string) $first->description, true) ?: [];
        $currency = strtoupper((string) ($booking->currency ?: ($snapshot['currency'] ?? $this->currency())));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) $currency = $this->currency();
        $events = $request->session()->get('analytics_pending_purchases', []);
        $events[(string)$booking->id] = ['event' => 'purchase', 'ecommerce' => ['transaction_id' => 'booking-'.$booking->id,
            'value' => (float) $booking->total_amount, 'currency' => $currency,
            'items' => [['item_id' => $this->bookingItemId($booking), 'item_category' => 'Accommodation', 'quantity' => 1]]]];
        $request->session()->put('analytics_pending_purchases', $events);
    }
}
