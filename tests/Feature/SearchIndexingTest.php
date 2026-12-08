<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventSearchIndexing;
use Tests\TestCase;

class SearchIndexingTest extends TestCase
{
    public function test_pages_tell_crawlers_not_to_index_or_follow(): void
    {
        $directive = PreventSearchIndexing::DIRECTIVE;

        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', $directive)
            ->assertSee('<meta name="robots" content="'.$directive.'">', false);

        $this->get('/khong-co-trang-nay')
            ->assertNotFound()
            ->assertHeader('X-Robots-Tag', $directive)
            ->assertSee('<meta name="robots" content="'.$directive.'">', false);
    }

    public function test_robots_txt_disallows_the_whole_site(): void
    {
        $rules = file_get_contents(public_path('robots.txt'));

        $this->assertIsString($rules);
        $this->assertStringContainsString('User-agent: *', $rules);
        $this->assertStringContainsString('Disallow: /', $rules);
        $this->assertStringNotContainsString("Disallow:\n", $rules);
    }
}
