<?php

namespace Tests\Feature;

use App\Models\{BasicSetting, BookingRequest, Payment, Property, User};
use App\Services\{AnalyticsTracking, WebsiteData};
use App\Services\Booking\Quote;
use App\Services\Spam\{Result, SpamProtection};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsTrackingTest extends TestCase
{
    private function tracking(array $settings = []): AnalyticsTracking
    {
        foreach ($settings + [
            'analytics_enabled'=>'1', 'analytics_datalayer_enabled'=>'1',
            'analytics_ga4_enabled'=>'1', 'analytics_ga4_id'=>'G-TEST123', 'analytics_ga4_owner'=>'website',
            'analytics_meta_enabled'=>'1', 'analytics_meta_id'=>'123456789', 'analytics_meta_owner'=>'website',
            'analytics_gtm_enabled'=>'1', 'analytics_gtm_id'=>'GTM-TEST123', 'payment_currency'=>'USD',
        ] as $key=>$value) BasicSetting::updateOrCreate(['name'=>$key], ['value'=>$value]);
        return new AnalyticsTracking(new WebsiteData());
    }

    private function request(string $url): Request
    {
        $request = Request::create($url);
        $request->setLaravelSession(app('session')->driver());
        return $request;
    }

    public function test_exact_live_hosts_are_the_only_hosts_that_can_deliver_even_in_production_env(): void
    {
        $tracking = $this->tracking();
        config(['app.env'=>'production']);
        foreach (['localhost','127.0.0.1','staging.lavidabelize.com','lavidabelize.com.example.test','preview.example.test'] as $host) {
            $config = $tracking->configuration($this->request('https://'.$host.'/'));
            $this->assertFalse($config['live']);
            $this->assertTrue($config['datalayer']);
            foreach (['ga4','meta','gtm'] as $provider) {
                $this->assertFalse($config[$provider]['enabled']);
                $this->assertSame('', $config[$provider]['id']);
            }
        }
        foreach (AnalyticsTracking::LIVE_HOSTS as $host) $this->assertTrue($tracking->configuration($this->request('https://'.$host.'/'))['gtm']['enabled']);
    }

    public function test_master_missing_ids_and_private_urls_fail_closed(): void
    {
        $tracking = $this->tracking(['analytics_enabled'=>'0']);
        $config = $tracking->configuration($this->request('https://lavidabelize.com/'));
        $this->assertFalse($config['datalayer']);
        $this->assertFalse($config['gtm']['enabled']);
        $tracking = $this->tracking(['analytics_ga4_id'=>'', 'analytics_meta_id'=>'bad', 'analytics_gtm_id'=>'GTM-X<script>']);
        foreach (['ga4','meta','gtm'] as $provider) $this->assertFalse($tracking->configuration($this->request('https://lavidabelize.com/'))[$provider]['enabled']);
        $tracking = $this->tracking();
        foreach (['/booking/pay/123?signature=secret', '/checkout?client_secret=private', '/contact?email=guest@example.test', '/conatct-us/123', '/review/private-token', '/booking-confirmed?booking_id=1', '/?unknown=private@example.test', '/booking/preview/1', '/booking/rental-aggrement/1', '/pms/booking/preview/1', '/check-payment/success/1', '/venmo-payment/success/1', '/pms/booking/payment/1'] as $path) {
            $config = $tracking->configuration($this->request('https://lavidabelize.com'.$path));
            foreach (['ga4','meta','gtm'] as $provider) $this->assertFalse($config[$provider]['enabled']);
        }
        $this->assertTrue($tracking->configuration($this->request('https://lavidabelize.com/booking/checkout/public-stay?check_in=2035-01-01&check_out=2035-01-03&adults=2'))['meta']['enabled']);
        $this->assertTrue($tracking->configuration($this->request('https://lavidabelize.com/pms/get-quote?property_id=10&start_date=2035-01-01&end_date=2035-01-03&adults=2&childs=1'))['meta']['enabled']);
    }

    public function test_provider_blocks_are_removed_from_custom_code_without_removing_separate_unrelated_code(): void
    {
        $tracking = $this->tracking();
        $safe = '<script>window.chatWidget = true;</script><div>Custom copy</div>';
        $html = $safe.'<script src="https://www.googletagmanager.com/gtm.js?id=GTM-TEST"></script>'
            .'<script>fbq("track", "PageView");</script><noscript><img src="https://www.facebook.com/tr?id=123"></noscript>'
            .'<link rel="preconnect" href="https://google-analytics.com">';
        $this->assertSame($safe, $tracking->customCode($html));
    }

    public function test_staging_layout_omits_legacy_provider_blocks_and_ids_but_retains_unrelated_code(): void
    {
        $this->tracking([
            'google-analytics'=>'<script>window.legacyAnalyticsShouldNeverRun=true;</script>',
            'google-tag-master'=>'<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TEST123"></iframe></noscript>',
            'facebook-pixel-code'=>'<script>fbq("init","123456789");</script>',
            'common-header-data'=>'<script>window.unrelatedHead=true;</script><script src="https://www.googletagmanager.com/gtm.js?id=GTM-TEST123"></script>',
            'common-footer-data'=>'<script>window.unrelatedFooter=true;</script><script>gtag("config","G-TEST123");</script>',
            'chat-bot'=>'<script>window.unrelatedChat=true;</script>',
        ]);
        $html = view('front.layouts.brad', ['data'=>new \App\Models\Cms(['name'=>'Preview'])])->render();
        foreach (['legacyAnalyticsShouldNeverRun','googletagmanager.com','fbq(', 'gtag(', 'GTM-TEST123','G-TEST123','123456789'] as $value) $this->assertStringNotContainsString($value, $html);
        foreach (['unrelatedHead','unrelatedFooter','unrelatedChat','vidaAnalyticsConfig','js/tracking.js'] as $value) $this->assertStringContainsString($value, $html);
        $this->assertStringContainsString('"live":false', $html);
    }

    public function test_settings_save_validates_ids_and_owners_and_persists_without_waiting_for_live(): void
    {
        $actor = User::create(['name'=>'Analytics admin','email'=>'analytics-admin@example.test','password'=>bcrypt('password')]);
        $this->actingAs($actor)->post('/admin/setting', [
            'analytics_enabled'=>'1', 'analytics_datalayer_enabled'=>'1', 'analytics_gtm_id'=>'GTM-TEST123',
            'analytics_gtm_enabled'=>'1', 'analytics_ga4_id'=>'G-TEST123', 'analytics_ga4_owner'=>'gtm',
            'analytics_meta_id'=>'123456789', 'analytics_meta_owner'=>'gtm',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('basic_settings', ['name'=>'analytics_gtm_id','value'=>'GTM-TEST123']);
        $this->assertDatabaseHas('basic_settings', ['name'=>'analytics_meta_owner','value'=>'gtm']);
        $html = $this->get('/admin/setting?tab=analytics')->assertOk()->getContent();
        $this->assertStringContainsString('id="custom-tabs-three-analytics-tab"', $html);
        $this->assertStringContainsString('Analytics &amp; Tracking', $html);
        foreach (['analytics_gtm_id','analytics_meta_id','analytics_ga4_id','google-analytics','google-tag-master','facebook-pixel-code'] as $name) {
            $this->assertSame(1, substr_count($html, 'name="'.$name.'"'), $name.' should have exactly one settings field');
        }
        $this->postJson('/admin/setting', ['analytics_gtm_id'=>'<script>bad</script>', 'analytics_meta_owner'=>'both'])
            ->assertUnprocessable()->assertJsonValidationErrors(['analytics_gtm_id','analytics_meta_owner']);
        $this->assertDatabaseHas('basic_settings', ['name'=>'analytics_gtm_id','value'=>'GTM-TEST123']);
    }

    public function test_page_and_checkout_events_use_route_templates_and_public_ecommerce_fields(): void
    {
        $tracking = $this->tracking();
        $request = $this->request('https://localhost/booking/checkout/condo-1?email=private@example.test&signature=private');
        $route = new \Illuminate\Routing\Route('GET', 'booking/checkout/{slug}', fn()=>null);
        $route->bind($request);
        $request->setRouteResolver(fn()=>$route);
        $quote = new Quote(); $quote->total = 450;
        $events = $tracking->pageEvents($request, ['property'=>Property::findOrFail(1),'quote'=>$quote]);
        $this->assertSame('/booking/checkout/condo-1', $events[0]['page_path']);
        $this->assertSame('view_item', $events[1]['event']);
        $this->assertSame('begin_checkout', $events[2]['event']);
        $this->assertSame(450.0, $events[2]['ecommerce']['value']);
        $this->assertSame('USD', $events[2]['ecommerce']['currency']);
        $this->assertStringNotContainsString('private', json_encode($events));
    }

    public function test_purchase_requires_verified_payment_and_is_once_per_booking_across_installments(): void
    {
        $tracking = $this->tracking();
        $request = $this->request('https://lavidabelize.com/payment-success?booking_id=1');
        $booking = BookingRequest::findOrFail(1);
        $tracking->queuePurchase($request, $booking);
        $this->assertSame([], $request->session()->get('analytics_events', []));
        $booking->update(['payment_status'=>'partially','total_amount'=>1000,'currency'=>'USD']);
        $first = Payment::create(['booking_id'=>1,'tran_id'=>'pi_private_reference','status'=>'pending','amount'=>250,'type'=>'stripe']);
        $tracking->queuePurchase($request, $booking, $first);
        $this->assertDatabaseCount('analytics_purchase_events', 0);
        $first->update(['status'=>'complete']);
        $tracking->queuePurchase($request, $booking, $first);
        $event = $request->session()->get('analytics_pending_purchases')['1'];
        $this->assertSame('purchase', $event['event']);
        $this->assertSame(1000.0, $event['ecommerce']['value']);
        $this->assertSame('booking-1', $event['ecommerce']['transaction_id']);
        $this->assertStringNotContainsString('private', json_encode($event));
        $this->assertDatabaseCount('analytics_purchase_events', 0);
        $request->session()->put('booking_confirmation_id',1);
        $unrelated = $tracking->pageEvents($this->request('https://lavidabelize.com/about-us'));
        $this->assertCount(0,array_filter($unrelated,fn($e)=>$e['event']==='purchase'));
        $this->assertDatabaseCount('analytics_purchase_events', 0);
        $confirmation = $tracking->pageEvents($this->request('https://lavidabelize.com/booking-confirmed'));
        $this->assertCount(1,array_filter($confirmation,fn($e)=>$e['event']==='purchase'));
        $tracking->queuePurchase($request, $booking, $first);
        $second = Payment::create(['booking_id'=>1,'tran_id'=>'pi_second','status'=>'complete','amount'=>750,'type'=>'stripe']);
        $booking->update(['payment_status'=>'paid']);
        $tracking->queuePurchase($request, $booking, $second);
        $this->assertSame([], $request->session()->get('analytics_events', []));
        $this->assertSame([], $request->session()->get('analytics_pending_purchases', []));
        $this->assertDatabaseCount('analytics_purchase_events', 1);
    }

    public function test_pms_quote_route_renders_checkout_event_from_explicit_checkout_template_context(): void
    {
        $this->tracking();
        $request = $this->request('https://localhost/pms/get-quote?property_id=10');
        $route = new \Illuminate\Routing\Route('GET', 'pms/get-quote', fn()=>null);
        $route->bind($request);
        $request->setRouteResolver(fn()=>$route);
        $this->app->instance('request', $request);
        $room = new \App\Models\Pms\PmsRoom(['name'=>'PMS Test Stay']);
        $room->id = 10; $room->exists = true;
        $quote = new Quote(); $quote->total=500;
        $cms = new \App\Models\Cms(['templete'=>'checkout']);
        $html = view('front.partials.analytics', ['property'=>$room,'quote'=>$quote,'cms'=>$cms,'checkoutCurrency'=>'BZD'])->render();
        preg_match('~<script id="vidaAnalyticsConfig"[^>]*>(.*?)</script>~s', $html, $match);
        $payload = json_decode($match[1],true,512,JSON_THROW_ON_ERROR);
        $checkout = collect($payload['events'])->firstWhere('event','begin_checkout');
        $this->assertNotNull($checkout);
        $this->assertSame(500, $checkout['ecommerce']['value']);
        $this->assertSame('BZD', $checkout['ecommerce']['currency']);
        $this->assertSame('pms-room-10', $checkout['ecommerce']['items'][0]['item_id']);
    }

    public function test_public_page_locations_keep_known_slugs_and_only_origin_referrer_while_private_ids_stay_redacted(): void
    {
        $tracking = $this->tracking();
        \App\Models\Cms::create(['seo_url'=>'contact-public','templete'=>'contact','name'=>'Public contact','publish'=>'published']);
        $request = $this->request('https://lavidabelize.com/contact-public');
        $route = new \Illuminate\Routing\Route('GET','{seo_url}',fn()=>null);
        $route->bind($request); $request->setRouteResolver(fn()=>$route);
        $request->headers->set('referer','https://search.example.test/results?email=private@example.test#private');
        $config = $tracking->configuration($request);
        $this->assertSame('https://lavidabelize.com/contact-public',$config['page_location']);
        $this->assertSame('https://search.example.test',$config['page_referrer']);
        $request = $this->request('https://lavidabelize.com/stay/condo-1');
        $route = new \Illuminate\Routing\Route('GET','stay/{seo_url}',fn()=>null);
        $route->bind($request); $request->setRouteResolver(fn()=>$route);
        $this->assertSame('https://lavidabelize.com/stay/condo-1',$tracking->configuration($request)['page_location']);
        $request = $this->request('https://lavidabelize.com/conatct-us/123');
        $route = new \Illuminate\Routing\Route('GET','conatct-us/{id}',fn()=>null);
        $route->bind($request); $request->setRouteResolver(fn()=>$route);
        $config = $tracking->configuration($request);
        $this->assertSame('https://lavidabelize.com/conatct-us/{id}',$config['page_location']);
        $this->assertFalse($config['meta']['enabled']);
    }

    public function test_published_aliases_pms_checkout_and_purchase_share_one_authoritative_item_identity_despite_id_collisions(): void
    {
        $tracking = $this->tracking();
        $room = \App\Models\Pms\PmsRoom::create(['pms_source'=>'hostaway','pms_property_id'=>'212730','pms_room_id'=>'212730','name'=>'PMS Stay','seo_url'=>'pms-stay','status'=>'true']);
        $native = Property::findOrFail(1);
        $native->update(['pms_source'=>'hostaway','pms_room_id'=>$room->id]);
        $alias = $native->replicate(); $alias->id=17; $alias->exists=true;
        foreach ([$native,$alias,$room] as $property) $this->assertSame('hostaway-212730',$tracking->itemId($property));
        $quote = new Quote(); $quote->total=400;
        $events = $tracking->pageEvents($this->request('https://localhost/pms/get-quote'),['property'=>$room,'quote'=>$quote,'is_checkout'=>true]);
        $this->assertSame('hostaway-212730',$events[1]['ecommerce']['items'][0]['item_id']);
        $this->assertSame('hostaway-212730',$events[2]['ecommerce']['items'][0]['item_id']);
        // The native Property and PMS room both have id=1. Explicit booking PMS
        // fields must resolve the room rather than accidentally choosing core id=1.
        $native->update(['pms_source'=>null,'pms_room_id'=>null]);
        $this->assertSame('property-1',$tracking->itemId($native));
        $booking = BookingRequest::findOrFail(1);
        $booking->update(['pms_source'=>'hostaway','pms_room_id'=>'212730','property_id'=>$room->id,'payment_status'=>'paid']);
        $payment = Payment::create(['booking_id'=>1,'status'=>'complete','type'=>'stripe','tran_id'=>'private-test-payment','amount'=>400]);
        $request = $this->request('https://localhost/payment/success/1');
        $tracking->queuePurchase($request,$booking,$payment);
        $this->assertSame('hostaway-212730',$request->session()->get('analytics_pending_purchases')['1']['ecommerce']['items'][0]['item_id']);
    }

    public function test_accepted_contact_exposes_only_the_safe_event_and_silent_spam_success_exposes_none(): void
    {
        $spam = \Mockery::mock(SpamProtection::class);
        $spam->shouldReceive('check')->once()->andReturn(Result::silentFail('honeypot'));
        $this->app->instance(SpamProtection::class, $spam);
        $payload = ['name'=>'Private Guest','email'=>'private@example.test','message'=>'This is a private enquiry message that should never appear in analytics.'];
        $this->postJson('/contact-post', $payload)->assertOk()->assertJson(['success'=>true])->assertJsonMissingPath('tracking_event');
        $this->assertDatabaseCount('contactus_requests', 0);
        $spam = \Mockery::mock(SpamProtection::class);
        $spam->shouldReceive('check')->twice()->andReturn(Result::pass());
        $this->app->instance(SpamProtection::class, $spam);
        $response = $this->postJson('/contact-post', $payload)->assertOk();
        $this->assertSame(['event'=>'generate_lead','lead_type'=>'contact'], $response->json('tracking_event'));
        $this->assertSame(url('contact-request-received'), $response->json('redirect_url'));
        $this->assertDatabaseCount('contactus_requests', 1);
        $this->postJson('/contact-post', $payload)->assertOk()->assertJsonMissingPath('tracking_event');
        $this->assertDatabaseCount('contactus_requests', 2);
        $this->get('/contact-request-received')->assertOk()->assertSee('Private');
        $this->assertStringNotContainsString('private@example.test', json_encode(session('analytics_contact_recent')));
    }

    public function test_verified_receipt_redirects_to_a_clean_session_bound_confirmation_and_reports_purchase_once(): void
    {
        $this->tracking();
        BookingRequest::findOrFail(1)->update(['payment_status'=>'paid']);
        $payment = Payment::create(['booking_id'=>1,'status'=>'complete','type'=>'stripe','tran_id'=>'private-payment-reference','amount'=>400]);
        $this->get('/payment/success/'.$payment->id)->assertRedirect('/booking-confirmed')->assertSessionHas('booking_confirmation_id',1);
        $html = $this->get('/booking-confirmed')->assertOk()->getContent();
        preg_match('~<script id="vidaAnalyticsConfig"[^>]*>(.*?)</script>~s', $html, $match);
        $payload = json_decode($match[1],true,512,JSON_THROW_ON_ERROR);
        $this->assertCount(1,array_filter($payload['events'],fn($event)=>$event['event']==='purchase'));
        $this->assertStringNotContainsString('private-payment-reference',$match[1]);
        $this->assertStringNotContainsString('booking_id',$payload['config']['page_location']);
        $html = $this->get('/booking-confirmed')->assertOk()->getContent();
        preg_match('~<script id="vidaAnalyticsConfig"[^>]*>(.*?)</script>~s', $html, $match);
        $payload = json_decode($match[1],true,512,JSON_THROW_ON_ERROR);
        $this->assertCount(0,array_filter($payload['events'],fn($event)=>$event['event']==='purchase'));
        $this->assertSame(1,session('booking_confirmation_id'));
    }

    public function test_pms_receipt_always_uses_clean_confirmation_even_before_the_confirmation_cms_row_exists(): void
    {
        $this->tracking();
        \App\Models\Cms::where('seo_url','booking-confirmed')->delete();
        BookingRequest::findOrFail(1)->update(['payment_status'=>'paid']);
        Payment::create(['booking_id'=>1,'status'=>'complete','type'=>'stripe','tran_id'=>'private-pms-receipt-reference','amount'=>400]);
        $this->get('/pms/payment/success/1')->assertRedirect('/booking-confirmed')->assertSessionHas('booking_confirmation_id',1);
        $html = $this->get('/booking-confirmed')->assertOk()->getContent();
        preg_match('~<script id="vidaAnalyticsConfig"[^>]*>(.*?)</script>~s',$html,$match);
        $events = json_decode($match[1],true,512,JSON_THROW_ON_ERROR)['events'];
        $this->assertCount(1,array_filter($events,fn($e)=>$e['event']==='purchase'));
        $this->assertDatabaseHas('cms',['seo_url'=>'booking-confirmed']);
    }

    public function test_booking_request_tracking_only_follows_a_new_server_accepted_booking(): void
    {
        $spam = \Mockery::mock(SpamProtection::class);
        $spam->shouldReceive('check')->andReturn(Result::pass());
        $this->app->instance(SpamProtection::class, $spam);
        // Use the fixture's real future nightly rate for this local HTTP request.
        Property::findOrFail(1)->update(['standard_rate'=>200]);
        $payload = ['property_id'=>1,'check_in'=>'2035-06-01','check_out'=>'2035-06-03','adults'=>2,
            'name'=>'Private Guest','email'=>'private@example.test','message'=>'Private enquiry',
            'idempotency_key'=>(string) \Illuminate\Support\Str::uuid()];
        $response = $this->postJson('/booking/request',$payload)->assertOk();
        $this->assertSame(['event'=>'generate_lead','lead_type'=>'booking_request','property_id'=>'1'],$response->json('tracking_event'));
        $this->assertSame(url('booking-request-received'),$response->json('redirect_url'));
        $this->tracking();
        $html = $this->get('/booking-request-received')->assertOk()->getContent();
        preg_match('~<script id="vidaAnalyticsConfig"[^>]*>(.*?)</script>~s',$html,$match);
        $events = json_decode($match[1],true,512,JSON_THROW_ON_ERROR)['events'];
        $this->assertCount(1,array_filter($events,fn($event)=>$event['event']==='generate_lead'));
        $this->postJson('/booking/request',$payload)->assertOk()->assertJsonMissingPath('tracking_event');
        $spam = \Mockery::mock(SpamProtection::class);
        $spam->shouldReceive('check')->once()->andReturn(Result::silentFail('honeypot'));
        $this->app->instance(SpamProtection::class, $spam);
        $this->postJson('/booking/request',$payload)->assertOk()->assertJsonMissingPath('tracking_event');
    }
}
