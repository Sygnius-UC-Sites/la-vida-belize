<?php

namespace Tests\Feature;

use App\Models\{Cms, Faq, Property, PropertyGallery, Testimonial, User};
use App\Services\{SiteContent, WebsiteData};
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CmsPublicOutputTest extends TestCase
{
    private function owner(): User
    {
        return User::create(['name'=>'Content editor','email'=>uniqid('content-').'@example.test','password'=>bcrypt('password')]);
    }

    private function page(string $template): Cms
    {
        return Cms::create(['name'=>'Content proof '.$template,'seo_url'=>'content-proof-'.$template,'templete'=>$template,'publish'=>'published']);
    }

    private function publicPage(Cms $page)
    {
        return $this->get('/'.$page->seo_url);
    }

    public function test_every_current_page_control_saves_refreshes_and_renders(): void
    {
        $this->actingAs($this->owner());
        Property::findOrFail(1)->update(['is_home'=>'true']);
        $count = 0;
        foreach (glob(resource_path('views/front/content/*.json')) as $file) {
            $page = $this->page(basename($file, '.json'));
            $fields = app(SiteContent::class)->fields($page);
            $payload = ['name'=>$page->name,'seo_url'=>$page->seo_url,'templete'=>$page->templete,'publish'=>'published'];
            $proofs = [];
            foreach ($fields as $key=>$field) {
                // A chosen background photo intentionally replaces video. Check it separately below.
                if ($key === 'hero_background_image') continue;
                $marker = 'proof-'.$page->templete.'-'.$key;
                $type = $field['type'];
                $value = match ($type) {
                    'image', 'video' => 'uploads/'.$marker.'.'.($type === 'video' ? 'mp4' : 'webp'),
                    'url' => '/'.$marker,
                    'html' => '<span class="italic">'.$marker.'</span><br><strong>Formatted</strong>',
                    default => $marker,
                };
                if (isset($field['alias'])) $payload[$field['alias']] = $value;
                else $payload['brad_content'][$key] = $value;
                $proofs[$key] = [$marker,$value];
            }
            $this->put('/admin/cms/'.$page->id, $payload)->assertRedirect()->assertSessionMissing('errors');
            $edit = $this->get('/admin/cms/'.$page->id.'/edit')->assertOk();
            $public = $this->publicPage($page)->assertOk();
            foreach ($proofs as $key=>[$marker,$value]) {
                $this->assertSame($value, app(SiteContent::class)->value($page->fresh(),$key), $page->templete.' '.$key);
                $edit->assertSee($marker);
                $public->assertSee($marker, false);
                ++$count;
            }
        }
        $this->assertGreaterThan(250, $count);
    }

    public function test_photo_override_replaces_video_and_clear_or_omission_are_distinct(): void
    {
        $this->actingAs($this->owner());
        $page = $this->page('home');
        $base = ['name'=>$page->name,'seo_url'=>$page->seo_url,'templete'=>'home','publish'=>'published'];
        $this->put('/admin/cms/'.$page->id,$base+['brad_content'=>['hero_background_image'=>'uploads/selected-background.webp','content_007'=>'Saved button']])->assertRedirect();
        $this->publicPage($page)->assertSee('selected-background.webp')->assertDontSee('class="hero-video"',false);
        $this->put('/admin/cms/'.$page->id,$base+['hero_heading'=>'A changed heading'])->assertRedirect();
        $this->assertSame('Saved button',app(SiteContent::class)->value($page->fresh(),'content_007'));
        $this->put('/admin/cms/'.$page->id,$base+['brad_content'=>['hero_background_image'=>'','content_007'=>'']])->assertRedirect();
        $this->assertSame('',app(SiteContent::class)->value($page->fresh(),'content_007'));
        $this->publicPage($page)->assertSee('class="hero-video"',false)->assertDontSee('selected-background.webp');
    }

    public function test_general_settings_save_refresh_and_public_contact_header_footer_output(): void
    {
        $this->actingAs($this->owner());
        $values = ['website'=>'Proof Retreat','address'=>"Proof Street\nBelize",'mobile'=>'+501 555 8811','email'=>'proof@example.test','copyright'=>'Copyright proof','map'=>'https://maps.google.com/maps?q=Proof&output=embed','announcement_text'=>'Proof announcement','header_cta_label'=>'Plan a proof stay','footer_brand_sub'=>'Proof footer introduction','footer_discover_heading'=>'Proof discover','footer_stay_heading'=>'Proof stay','footer_contact_heading'=>'Proof contact','mobile_booking_label'=>'Proof mobile booking','footer_discover_links'=>json_encode([['label'=>'Proof discovery link','url'=>'/contact']]),'footer_stay_links'=>json_encode([['label'=>'Proof stay link','url'=>'/properties']]),'nav_menu'=>json_encode([['label'=>'Proof navigation','url'=>'/contact']]),'instagram'=>'https://instagram.com/proof-retreat','common-header-data'=>'<meta name="global-proof" content="head">','common-footer-data'=>'<div id="global-footer-proof"></div>'];
        $values += ['header_logo'=>'uploads/proof-header-logo.webp','footer_logo'=>'uploads/proof-footer-logo.webp','favicon'=>'uploads/proof-favicon.webp','booking_checkin_prompt'=>'Proof checkin prompt','booking_checkout_prompt'=>'Proof checkout prompt','booking_clear_label'=>'Proof clear dates','booking_hint'=>'Proof calendar hint','booking_adults_label'=>'Proof adults','booking_adults_note'=>'Proof adult ages','booking_children_label'=>'Proof children','booking_children_note'=>'Proof child ages','booking_close_label'=>'Proof close picker','booking_guest_singular'=>'proofguest','booking_guest_plural'=>'proofguests'];
        $this->post('/admin/setting',$values)->assertRedirect()->assertSessionMissing('errors');
        $this->get('/admin/setting')->assertOk()->assertSee('Proof announcement')->assertSee('Proof Retreat');
        $page = $this->get('/contact')->assertOk();
        foreach (['Proof Retreat','Proof Street','Belize','+501 555 8811','proof@example.test','Copyright proof','Proof announcement','Plan a proof stay','Proof footer introduction','Proof discover','Proof stay','Proof contact','Proof mobile booking','Proof discovery link','Proof stay link','Proof navigation','https://instagram.com/proof-retreat','global-proof','global-footer-proof'] as $value) $page->assertSee($value,false);
        foreach (['proof-header-logo.webp','proof-footer-logo.webp','proof-favicon.webp','Proof checkin prompt','Proof checkout prompt','Proof clear dates','Proof calendar hint','Proof adults','Proof adult ages','Proof children','Proof child ages','Proof close picker','proofguest','proofguests'] as $value) $page->assertSee($value,false);
        $this->post('/admin/setting',['announcement_text'=>''])->assertRedirect();
        $this->get('/contact')->assertDontSee('Proof announcement')->assertSee('Proof footer introduction');
    }

    public function test_property_records_drive_cards_search_gallery_capacity_order_and_visibility(): void
    {
        $property = Property::findOrFail(1);
        $property->update(['name'=>'Edited property name','seo_url'=>'edited-property-slug','feature_image'=>'uploads/edited-feature.webp','sleeps'=>8,'beds'=>5,'bathroom'=>3,'standard_rate'=>321,'is_home'=>'true','ordering'=>0,'card_heading'=>null,'card_subtitle'=>'Edited home subtitle','card_description'=>'Edited home description','subtitle'=>'Edited list description']);
        PropertyGallery::create(['property_id'=>$property->id,'status'=>'true','image'=>'uploads/edited-gallery.webp','sorting'=>0]);
        $home = $this->get('/')->assertOk();
        foreach (['Edited property name','edited-property-slug','edited-feature.webp','edited-gallery.webp','Edited home subtitle','Edited home description','Up to 8 guests','5 beds','3 baths'] as $value) $home->assertSee($value,false);
        $payload = app(WebsiteData::class)->payload();
        $this->assertSame(8,$payload['capacity']['property-'.$property->id]);
        $this->assertStringEndsWith('/stay/edited-property-slug',$payload['listings']['property-'.$property->id]);
        $this->get('/properties')->assertOk()->assertSee('From $321 / night',false)->assertSee('Edited list description');
        $detail = $this->get('/stay/edited-property-slug')->assertOk();
        preg_match('~<div class="stay-mosaic"[\s\S]*?<img[^>]+src="([^"]+)"~', $detail->getContent(), $cover);
        $this->assertStringEndsWith('/uploads/edited-feature.webp', $cover[1]);
        $detail->assertSee('edited-gallery.webp');
        $property->update(['status'=>'false']);
        $this->get('/')->assertDontSee('Edited property name')->assertDontSee('edited-gallery.webp');
        $this->get('/properties')->assertDontSee('Edited property name');
    }

    public function test_faqs_and_reviews_follow_their_modules_and_home_visibility(): void
    {
        $this->actingAs($this->owner());
        $faq=Faq::create(['question'=>'Original proof question','answer'=>'Original answer','property_id'=>0]);
        $this->put('/admin/faqs/'.$faq->id,['question'=>'Edited proof question','answer'=>'Edited proof answer','type'=>'booking','property_id'=>0])->assertRedirect();
        $this->get('/faq')->assertOk()->assertSee('Edited proof question')->assertSee('Edited proof answer')->assertDontSee('Original proof question');
        $review=Testimonial::create(['name'=>'Proof guest','message'=>'Original proof review','status'=>'false','is_home'=>'false']);
        $this->put('/admin/testimonials/'.$review->id,['name'=>'Proof guest','message'=>'Edited public review','profile'=>'Proof stay caption','home_excerpt'=>'Edited home excerpt','home_meta'=>'Proof home caption','home_order'=>0,'status'=>'true','is_home'=>'true'])->assertRedirect();
        $this->get('/reviews')->assertOk()->assertSee('Edited public review')->assertSee('Proof stay caption');
        $this->get('/')->assertOk()->assertSee('Edited home excerpt')->assertSee('Proof home caption');
        $review->refresh()->update(['status'=>'false']);
        $this->get('/reviews')->assertDontSee('Edited public review');
        $this->get('/')->assertDontSee('Edited home excerpt');
    }

    public function test_navigation_hides_drafts_and_disabled_features_and_page_code_renders(): void
    {
        $page=Cms::where('seo_url','about-us')->firstOrFail();
        $page->update(['publish'=>'draft']);
        DB::table('basic_settings')->updateOrInsert(['name'=>'feature_flags'],['value'=>json_encode(['front_reviews'=>false])]);
        $home=$this->get('/')->assertOk();
        preg_match_all('~<(?:header|footer)\b[\s\S]*?</(?:header|footer)>~', $home->getContent(), $navigation);
        $this->assertStringNotContainsString('href="'.url('/about-us').'"', implode('', $navigation[0]));
        $this->assertStringNotContainsString('href="'.url('/reviews').'"', implode('', $navigation[0]));
        $page=$this->page('about');
        $page->update(['header_section'=>'<meta name="page-proof" content="head">','seo_section'=>'<script type="application/ld+json">{"proof":true}</script>','footer_section'=>'<div id="page-footer-proof"></div>']);
        $this->publicPage($page)->assertOk()->assertSee('name="page-proof"',false)->assertSee('"proof":true',false)->assertSee('id="page-footer-proof"',false);
    }

    public function test_system_forms_only_offer_supported_fields_and_canonical_aliases_redirect(): void
    {
        $this->actingAs($this->owner());
        foreach (['checkout','payment-success','payment-failed','magic-link-payment','magic-link-expired','booking-confirmed','booking-request-received','booking'] as $template) {
            $page=Cms::firstOrCreate(['seo_url'=>$template],['name'=>$template,'templete'=>$template,'publish'=>'published']);
            $edit=$this->get('/admin/cms/'.$page->id.'/edit')->assertOk();
            foreach (['shortDescription','mediumDescription','longDescription','ui_labels'] as $unused) $edit->assertDontSee('name="'.$unused.'"',false);
            $edit->assertSee('name="publish"',false)->assertSee('name="meta_title"',false);
            if($template!=='booking') $edit->assertDontSee('name="inner_banner_image"',false);
        }
        foreach(['privacy-policy'=>'privacy','terms-of-service'=>'terms','booking-confirmed-instant'=>'booking-confirmed'] as $alias=>$canonical) {
            $source=Cms::firstOrCreate(['seo_url'=>$alias],['name'=>$alias,'templete'=>$alias==='booking-confirmed-instant'?'booking-confirmed':'legal-page','publish'=>'published']);
            $target=Cms::where('seo_url',$canonical)->firstOrFail();
            $this->get('/admin/cms/'.$source->id.'/edit')->assertRedirect(route('cms.edit',$target->id));
        }
    }

    public function test_confirmation_native_labels_save_refresh_render_and_preserve_omitted_values(): void
    {
        $this->actingAs($this->owner());
        // The help labels render only when these contact channels exist.
        // Define them explicitly rather than inheriting another test's boot data.
        \Illuminate\Support\Facades\View::share('setting_data', ['email'=>'host@example.test','mobile'=>'+501 555 1234']);
        Property::findOrFail(1)->update(['cancellation_policy'=>'Proof cancellation policy']);
        DB::table('booking_requests')->where('id',1)->update(['amount_data'=>json_encode(['installments'=>[['amount'=>200,'is_current'=>true],['amount'=>200,'is_current'=>false]]])]);
        $page=Cms::firstOrCreate(['seo_url'=>'booking-confirmed'],['name'=>'Confirmation','templete'=>'booking-confirmed','publish'=>'published']);
        $base=['name'=>$page->name,'seo_url'=>$page->seo_url,'templete'=>$page->templete,'publish'=>'published'];
        $values=[];
        foreach(app(SiteContent::class)->systemLabels($page) as $key=>$field) $values[$key]='system-proof-'.$key;
        $this->put('/admin/cms/'.$page->id,$base+['system_labels'=>$values])->assertRedirect()->assertSessionMissing('errors');
        $edit=$this->get('/admin/cms/'.$page->id.'/edit')->assertOk();
        $public=$this->get('/booking-confirmed?booking_id=1')->assertOk();
        foreach($values as $key=>$value) {$edit->assertSee($value);if(str_starts_with($key,'bc_')) $public->assertSee($value);}
        $this->put('/admin/cms/'.$page->id,$base+['system_labels'=>['bc_back_home'=>'']])->assertRedirect();
        $this->get('/booking-confirmed')->assertOk()->assertDontSee('system-proof-bc_back_home');
        $this->assertSame('',\Helper::label($page->fresh(),'bc_back_home','default'));
        $this->assertSame('system-proof-bc_stay_title',\Helper::label($page->fresh(),'bc_stay_title','default'));
    }

    public function test_system_cms_scope_renders_its_metadata_and_snippets_and_message_clears(): void
    {
        $this->actingAs($this->owner());
        $page=$this->page('magic-link-expired');
        $base=['name'=>$page->name,'seo_url'=>$page->seo_url,'templete'=>$page->templete,'publish'=>'published'];
        $this->put('/admin/cms/'.$page->id,$base+['meta_title'=>'System proof title','meta_description'=>'System proof description','meta_keywords'=>'system-proof-keywords','description'=>'System proof message','header_section'=>'<meta name="system-proof-head" content="yes">','seo_section'=>'<script type="application/ld+json">{"system-proof":true}</script>','footer_section'=>'<div id="system-proof-footer"></div>'])->assertRedirect();
        $html=view('front.static.magic-link-expired',['cms'=>$page->fresh()])->render();
        foreach(['System proof title','System proof description','system-proof-keywords','System proof message','system-proof-head','"system-proof":true','system-proof-footer'] as $value) $this->assertStringContainsString($value,$html);
        $this->put('/admin/cms/'.$page->id,$base+['description'=>''])->assertRedirect();
        $this->assertSame('',$page->fresh()->description);
        $this->assertStringNotContainsString('System proof message',view('front.static.magic-link-expired',['cms'=>$page->fresh()])->render());
    }
}
