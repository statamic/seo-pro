<?php

namespace Tests\BrokenLinks;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\SeoPro\BrokenLinks\LinkChecker;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\Facades;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class LinkCheckerTest extends TestCase
{
    use FakesHostResolution;
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function it_records_when_a_link_broke()
    {
        Http::fake(['*' => Http::response(status: 404)]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->save();

        $this->travelTo('2026-09-01 12:00:00');
        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->travelTo('2026-09-02 12:00:00');
        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertEquals('2026-09-01 12:00:00', Facades\ExternalLink::find('abc')->brokenSince()->toDateTimeString());
    }

    #[Test]
    public function it_marks_a_link_as_broken_when_it_redirects_in_a_loop()
    {
        Http::fake(['*' => Http::response(status: 301, headers: ['Location' => 'https://example.com/loop'])]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/loop')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertNotNull(Facades\ExternalLink::find('abc')->brokenSince());
    }

    #[Test]
    public function it_clears_when_a_link_broke_once_it_recovers()
    {
        Http::fake(['*' => Http::response()]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/fixed')
            ->brokenSince(now()->subDay())
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertNull(Facades\ExternalLink::find('abc')->brokenSince());
    }

    #[Test]
    public function it_describes_the_response_a_link_returned()
    {
        Http::fake(['*' => Http::response(status: 404)]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertEquals('404 Not Found', Facades\ExternalLink::find('abc')->response());
    }

    #[Test]
    #[DataProvider('connectionErrorProvider')]
    public function it_describes_why_a_link_could_not_be_reached(string $error, string $response)
    {
        Http::fake(['*' => fn ($request) => Create::rejectionFor(new ConnectException($error, $request->toPsrRequest()))]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertNotNull(Facades\ExternalLink::find('abc')->brokenSince());
        $this->assertEquals($response, Facades\ExternalLink::find('abc')->response());
    }

    #[Test]
    public function it_retries_with_a_get_request_when_head_requests_are_not_allowed()
    {
        Http::fake(fn ($request) => $request->method() === 'HEAD' ? Http::response(status: 405) : Http::response());

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/page')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        Http::assertSentCount(2);
        $this->assertNull(Facades\ExternalLink::find('abc')->brokenSince());
    }

    #[Test]
    public function it_does_not_retry_links_that_could_not_be_reached()
    {
        $attempts = 0;

        Http::fake(['*' => function ($request) use (&$attempts) {
            $attempts++;

            return Create::rejectionFor(new ConnectException('cURL error 6: Could not resolve host', $request->toPsrRequest()));
        }]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertEquals(1, $attempts);
    }

    #[Test]
    public function it_does_not_bring_back_a_link_that_was_deleted_while_being_checked()
    {
        $link = Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/removed');

        $link->save();

        Http::fake(['*' => function () use ($link) {
            $link->delete();

            return Http::response();
        }]);

        app(LinkChecker::class)->check(collect([clone $link]));

        $this->assertNull(Facades\ExternalLink::find('abc'));
    }

    #[Test]
    public function it_keeps_references_added_while_a_link_was_being_checked()
    {
        $link = Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/page');

        $link->save();

        Http::fake(['*' => function () {
            Facades\ExternalLink::find('abc')
                ->references([
                    new Reference(type: 'entry', id: '1', site: 'default'),
                ])
                ->save();

            return Http::response();
        }]);

        app(LinkChecker::class)->check(collect([clone $link]));

        $this->assertNull(Facades\ExternalLink::find('abc')->brokenSince());
        $this->assertCount(1, Facades\ExternalLink::find('abc')->references());
    }

    #[Test]
    #[DataProvider('privateAddressProvider')]
    public function it_does_not_request_links_that_point_at_private_addresses(string $url)
    {
        Facades\ExternalLink::make()
            ->id('abc')
            ->url($url)
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertNotNull(Facades\ExternalLink::find('abc')->brokenSince());
        $this->assertEquals('Private address', Facades\ExternalLink::find('abc')->response());
    }

    #[Test]
    public function it_does_not_request_links_whose_host_cannot_be_resolved()
    {
        Http::fake();

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://unknown.example.com/')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        Http::assertNothingSent();
        $this->assertEquals('Host not found', Facades\ExternalLink::find('abc')->response());
    }

    #[Test]
    public function it_does_not_follow_redirects_to_private_addresses()
    {
        Http::fake([
            'https://example.com/*' => Http::response(status: 302, headers: ['Location' => 'http://127.0.0.1:9/admin']),
        ]);

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/redirect')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertEquals('Private address', Facades\ExternalLink::find('abc')->response());
    }

    #[Test]
    public function it_requests_international_domain_names_using_punycode()
    {
        Http::fake();

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://bücher.example/')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        Http::assertSent(fn ($request): bool => $request->toPsrRequest()->getUri()->getHost() === 'xn--bcher-kva.example');
        $this->assertNull(Facades\ExternalLink::find('abc')->brokenSince());
    }

    #[Test]
    public function it_checks_links_to_public_ipv6_addresses()
    {
        Http::fake();

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('http://[2606:4700::1111]:8080/')
            ->save();

        app(LinkChecker::class)->check(collect([Facades\ExternalLink::find('abc')]));

        $this->assertEquals('200 OK', Facades\ExternalLink::find('abc')->response());
    }

    public static function privateAddressProvider(): array
    {
        return [
            'loopback shorthand' => ['http://127.1:9/'],
            'localhost' => ['http://localhost:9/'],
            'ipv6 loopback' => ['http://[::1]:9/'],
            'ipv4-mapped ipv6 loopback' => ['http://[::ffff:7f00:1]:9/'],
            'cloud metadata' => ['http://169.254.169.254/latest/meta-data/'],
            'cloud metadata through nat64' => ['http://[64:ff9b::a9fe:a9fe]/latest/meta-data/'],
            'shared address space' => ['http://100.64.0.1/'],
            'public hostname resolving to a private address' => ['http://internal.example.com/'],
        ];
    }

    public static function connectionErrorProvider(): array
    {
        return [
            'host not found' => ['cURL error 6: Could not resolve host: example.com', 'Host not found'],
            'connection refused' => ['cURL error 7: Failed to connect to example.com port 443', 'Connection refused'],
            'timed out' => ['cURL error 28: Operation timed out after 10001 milliseconds', 'Timed out'],
            'ssl error' => ['cURL error 60: SSL certificate problem: certificate has expired', 'SSL error'],
            'anything else' => ['cURL error 56: Recv failure: Connection reset by peer', "Couldn't connect"],
        ];
    }
}
