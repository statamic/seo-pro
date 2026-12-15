<?php

namespace Tests\BrokenLinks\Eloquent;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Statamic\SeoPro\BrokenLinks\ExternalLink;
use Statamic\SeoPro\Facades;
use Tests\BrokenLinks\FakesHostResolution;
use Tests\TestCase;

class CheckBrokenLinksCommandTest extends TestCase
{
    use FakesHostResolution;
    use RefreshDatabase;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('statamic.seo-pro.broken_links.enabled', true);
        $app['config']->set('statamic.seo-pro.broken_links.driver', 'database');
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../src/Commands/stubs');
    }

    #[Test]
    public function it_checks_the_most_overdue_links_first_up_to_the_batch_size()
    {
        Http::fake(['*' => Http::response()]);

        config()->set('statamic.seo-pro.broken_links.check.batch_size', 2);

        $recent = $this->createLink('https://example.com/recent', now()->subMinute());
        $oldest = $this->createLink('https://example.com/oldest', now()->subDay());
        $older = $this->createLink('https://example.com/older', now()->subHour());
        $later = $this->createLink('https://example.com/later', now()->addHour());

        $this->artisan('statamic:seo-pro:check-broken-links')
            ->expectsOutputToContain('Checked 2 link(s).');

        $this->assertNotNull(Facades\ExternalLink::find($oldest->id())->checkedAt());
        $this->assertNotNull(Facades\ExternalLink::find($older->id())->checkedAt());
        $this->assertNull(Facades\ExternalLink::find($recent->id())->checkedAt());
        $this->assertNull(Facades\ExternalLink::find($later->id())->checkedAt());
    }

    #[Test]
    public function it_keeps_each_response_with_its_link_when_retrying_part_of_a_batch()
    {
        Http::fake([
            'https://example.com/retry' => fn ($request) => Http::response(status: $request->method() === 'HEAD' ? 405 : 200),
            'https://example.com/gone' => Http::response(status: 404),
        ]);

        $retry = $this->createLink('https://example.com/retry', now()->subHour());
        $gone = $this->createLink('https://example.com/gone', now()->subMinute());

        $this->artisan('statamic:seo-pro:check-broken-links')
            ->assertSuccessful();

        $this->assertSame(200, Facades\ExternalLink::find($retry->id())->statusCode());
        $this->assertSame(404, Facades\ExternalLink::find($gone->id())->statusCode());
    }

    private function createLink(string $url, $nextCheckAt): ExternalLink
    {
        $link = Facades\ExternalLink::make()
            ->url($url)
            ->nextCheckAt($nextCheckAt);

        $link->save();

        return $link;
    }
}
