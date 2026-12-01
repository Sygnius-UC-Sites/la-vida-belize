<?php

namespace Tests\Feature;

use App\Models\{Cms, User};
use App\Services\SiteContent;
use Tests\TestCase;

class CmsFieldHeadingTest extends TestCase
{
    public function test_home_experience_fields_keep_stable_headings_and_update_the_correct_elements(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Cms::firstOrCreate(['seo_url'=>'home'], ['name'=>'Home', 'templete'=>'home', 'publish'=>'published']);
        $fields = app(SiteContent::class)->fields($page);
        $values = [];
        for ($number=84; $number<=98; $number++) {
            $key = sprintf('content_%03d', $number);
            $values[$key] = $number===89 ? '/experience#field-heading-proof' : 'Field proof '.$number;
        }
        $this->put('/admin/cms/'.$page->id, ['name'=>$page->name, 'seo_url'=>'home', 'templete'=>'home', 'publish'=>'published', 'brad_content'=>$values])
            ->assertRedirect()->assertSessionHasNoErrors();
        $admin = $this->get('/admin/cms/'.$page->id.'/edit')->assertOk();
        $xpath = $this->xpath($admin->getContent());
        foreach ($values as $key=>$value) {
            $this->assertSame($fields[$key]['label'], trim($xpath->evaluate('string(//label[@for="content-'.$key.'"])')));
            $this->assertSame($value, $xpath->evaluate('string(//input[@id="content-'.$key.'"]/@value)') ?: $xpath->evaluate('string(//textarea[@id="content-'.$key.'"])'));
            $this->assertSame($value, app(SiteContent::class)->value($page->fresh(), $key));
        }
        $public = $this->get('/')->assertOk();
        $xpath = $this->xpath($public->getContent());
        $section = '//section[@id="experience"]';
        $this->assertSame('Field proof 84', trim($xpath->evaluate('string('.$section.'//div[contains(@class,"eyebrow")])')));
        $this->assertSame('Field proof 85', trim($xpath->evaluate('string('.$section.'//h2/text()[1])')));
        $this->assertSame('Field proof 86', trim($xpath->evaluate('string('.$section.'//h2/i)')));
        $this->assertSame('Field proof 87', trim($xpath->evaluate('string('.$section.'//h2/text()[last()])')));
        $this->assertSame('Field proof 88', trim($xpath->evaluate('string('.$section.'/div[@class="wrap"]/p)')));
        $this->assertSame(url('/experience#field-heading-proof'), $xpath->evaluate('string('.$section.'//a/@href)'));
        $this->assertSame('Field proof 90', trim($xpath->evaluate('string('.$section.'//a/text()[1])')));
        for ($item=1; $item<=4; $item++) {
            $number = 89 + $item*2;
            $path = $section.'//div[contains(@class,"feature-item")]['.$item.']';
            $this->assertSame('Field proof '.$number, trim($xpath->evaluate('string('.$path.'/b)')));
            $this->assertSame('Field proof '.($number+1), trim($xpath->evaluate('string('.$path.'/text()[last()])')));
        }
        // Updating a second value keeps the label and the neighboring field stable.
        $this->put('/admin/cms/'.$page->id, ['name'=>$page->name,'seo_url'=>'home','templete'=>'home','publish'=>'published','brad_content'=>['content_088'=>'Second saved description']])->assertRedirect();
        $this->get('/admin/cms/'.$page->id.'/edit')->assertSee($fields['content_088']['label'])->assertSee('Second saved description');
        $this->get('/')->assertSee('Second saved description')->assertSee('Field proof 84');
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($document);
    }
}
