<?php

namespace Tests\Feature;

use App\Models\Cms;
use Tests\TestCase;

class CmsPublicationVisibilityTest extends TestCase
{
    public function test_guest_route_hides_draft_and_shows_published_page(): void
    {
        $page = Cms::where('seo_url', 'about-us')->firstOrFail();
        $page->update(['publish' => 'draft']);
        $this->get('/about-us')->assertNotFound();
        $page->update(['publish' => 'published']);
        $this->get('/about-us')->assertOk();
    }

    public function test_homepage_cannot_bypass_draft_visibility(): void
    {
        $page = Cms::where('seo_url', 'home')->firstOrFail();
        $page->update(['publish' => 'draft']);
        $this->get('/')->assertNotFound();
        $page->update(['publish' => 'published']);
        $this->get('/')->assertOk();
    }
}
