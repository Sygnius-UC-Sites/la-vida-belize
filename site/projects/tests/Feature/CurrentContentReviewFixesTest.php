<?php

namespace Tests\Feature;

use App\Models\{Cms,Property,Testimonial,User,BookingRequest};
use App\Services\{SiteContent,WebsiteData};
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CurrentContentReviewFixesTest extends TestCase
{
    private function owner(): void
    {
        $this->actingAs(User::create(['name'=>'Review fixes editor','email'=>uniqid('review-fixes-').'@example.test','password'=>bcrypt('password')]));
    }

    public function test_reviewer_photo_and_actual_score_round_trip_to_all_review_views(): void
    {
        $this->owner();
        $review=Testimonial::create(['name'=>'Photo score guest','message'=>'Photo score review','status'=>'true','is_home'=>'true','property_id'=>1,'home_order'=>0]);
        $this->put('/admin/testimonials/'.$review->id,['name'=>$review->name,'message'=>$review->message,'image'=>'assets/hero-poster.webp','score'=>4,'status'=>'true','is_home'=>'true','property_id'=>1,'home_order'=>0])->assertRedirect()->assertSessionMissing('errors');
        $this->get('/admin/testimonials/'.$review->id.'/edit')->assertOk()->assertSee('assets/hero-poster.webp');
        foreach(['/','/reviews','/stay/condo-1'] as $url) $this->get($url)->assertOk()->assertSee('assets/hero-poster.webp')->assertSee('aria-label="4 out of 5"',false)->assertSee('★★★★☆',false);
        $payload=app(WebsiteData::class)->payload();
        $this->assertSame(4.0,$payload['reviews'][0]['score']);
        $this->assertStringEndsWith('/assets/hero-poster.webp',$payload['reviews'][0]['image']);
        foreach([6,-1] as $invalid) $this->put('/admin/testimonials/'.$review->id,['score'=>$invalid])->assertSessionHasErrors('score');
        $this->assertSame('4',(string)$review->fresh()->score);
        $this->put('/admin/testimonials/'.$review->id,['score'=>0])->assertRedirect()->assertSessionMissing('errors');
        $this->get('/reviews')->assertSee('aria-label="0 out of 5"',false)->assertSee('☆☆☆☆☆',false);
    }

    public function test_shared_card_labels_cta_destinations_and_every_shared_copy_field_save_and_render(): void
    {
        $this->owner();
        $property=Property::findOrFail(1);$property->update(['is_home'=>'true','sleeps'=>2,'beds'=>2,'bathroom'=>2]);
        $single=$property->replicate();$single->name='Single proof';$single->seo_url='single-proof';$single->sleeps=1;$single->beds=1;$single->bathroom=1;$single->save();
        $values=['header_cta_url'=>'/contact#proof-header','mobile_booking_url'=>'/groups#proof-mobile'];
        foreach(['from_label','up_to_label','guest_singular','guest_plural','bed_singular','bed_plural','bath_singular','bath_plural','night_label'] as $key) $values['property_card_'.$key]='card-proof-'.$key;
        foreach(app(WebsiteData::class)->copyDefinitions() as $key=>$definition) $values[$key]='copy-proof-'.$key;
        $this->post('/admin/setting',$values)->assertRedirect()->assertSessionMissing('errors');
        $edit=$this->get('/admin/setting')->assertOk();$home=$this->get('/')->assertOk();$list=$this->get('/properties')->assertOk();
        foreach($values as $key=>$value) {
            $edit->assertSee($value);
            if(str_starts_with($key,'property_card_')) $this->assertStringContainsString($value,$home->getContent().$list->getContent());
            else $home->assertSee($value,false);
        }
        $home->assertSee('href="'.url('/contact#proof-header').'"',false)->assertSee('href="'.url('/groups#proof-mobile').'"',false);
        $this->post('/admin/setting',['header_cta_url'=>'javascript:alert(1)'])->assertSessionHasErrors('header_cta_url');
        $this->post('/admin/setting',['header_cta_url'=>'','mobile_booking_url'=>''])->assertRedirect();
        $this->get('/')->assertSee('class="nav-cta" href="#booking"',false);
    }

    public function test_every_system_label_has_a_live_binding_and_native_save_refresh_reader(): void
    {
        $this->owner();$count=0;
        foreach(glob(resource_path('views/front/content-system/*.json')) as $manifest) {
            $template=basename($manifest,'.json');
            $page=Cms::firstOrCreate(['seo_url'=>$template],['name'=>'System '.$template,'templete'=>$template,'publish'=>'published']);
            $page->update(['templete'=>$template]);
            $values=[];foreach(app(SiteContent::class)->systemLabels($page) as $key=>$field) $values[$key]='system-all-'.$template.'-'.$key;
            $this->put('/admin/cms/'.$page->id,['name'=>$page->name,'seo_url'=>$page->seo_url,'templete'=>$template,'publish'=>'published','system_labels'=>$values])->assertRedirect()->assertSessionMissing('errors');
            $edit=$this->get('/admin/cms/'.$page->id.'/edit')->assertOk();
            $source=file_get_contents(resource_path('views/front/static/'.$template.'.blade.php'));
            foreach($values as $key=>$value) {
                $edit->assertSee($value);
                $this->assertSame($value,\Helper::label($page->fresh(),$key,'fallback'));
                $this->assertStringContainsString($key,$source, $template.' has a live reader for '.$key);
                ++$count;
            }
            if(in_array($template,['payment-success','payment-failed','booking-confirmed','booking-request-received'])) {
                $public=$this->get('/'.$template.'?booking_id=1')->assertOk();
                $this->assertStringContainsString('system-all-'.$template.'-',$public->getContent());
            } elseif($template==='magic-link-expired') {
                $this->assertStringContainsString('system-all-'.$template.'-',view('front.static.magic-link-expired',['cms'=>$page->fresh()])->render());
            } elseif($template==='magic-link-payment') {
                $html=view('front.static.magic-link-payment',['cms'=>$page->fresh(),'booking'=>BookingRequest::findOrFail(1),'property'=>Property::findOrFail(1),'enabledGateways'=>[]])->render();
                $this->assertStringContainsString('system-all-'.$template.'-',$html);
            } elseif($template==='booking') {
                $this->get('/stays')->assertOk()->assertSee('system-all-booking-',false);
            } else {
                Property::findOrFail(1)->update(['sleeps'=>8,'no_of_guest'=>8,'min_stay'=>1]);
                $this->get('/booking/checkout/condo-1?check_in='.now()->addDays(40)->toDateString().'&check_out='.now()->addDays(43)->toDateString().'&adults=2')->assertOk()->assertSee('system-all-checkout-',false);
            }
        }
        $this->assertGreaterThan(220,$count);
    }

    public function test_original_first_faq_copy_and_additional_legacy_aliases_are_preserved(): void
    {
        $this->owner();
        $this->assertDatabaseHas('faqs',['question'=>'How do I book?','answer'=>'Use the availability search on this site to choose dates, guests and a home. You will continue to our Hostaway reservation pages for live rates and payment. You can also email info@lavidabelize.com or call +1 877-823-5493.']);
        foreach(['contact-us'=>'contact','our-story'=>'about-us','faqs'=>'faq','experiences'=>'experience','explore'=>'attractions'] as $alias=>$canonical) {
            $page=Cms::firstOrCreate(['seo_url'=>$alias],['name'=>$alias,'templete'=>'common','publish'=>'published']);
            $target=Cms::where('seo_url',$canonical)->firstOrFail();
            $this->get('/admin/cms/'.$page->id.'/edit')->assertRedirect(route('cms.edit',$target->id));
        }
    }
}
