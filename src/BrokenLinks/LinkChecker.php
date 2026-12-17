<?php

namespace Statamic\SeoPro\BrokenLinks;

use Carbon\CarbonInterval;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Statamic\Exceptions\NonPublicRemoteUrlException;
use Statamic\Exceptions\UnresolvableRemoteUrlException;
use Statamic\SeoPro\Facades;
use Throwable;

class LinkChecker
{
    public function check(Collection $links): void
    {
        $concurrency = max(1, (int) config('statamic.seo-pro.broken_links.check.concurrency', 10));

        foreach ($links->chunk($concurrency) as $chunk) {
            $responses = $this->request($chunk, 'head');

            $retries = $chunk->filter(function (ExternalLink $link) use ($responses): bool {
                $response = $responses[$link->id()];

                return $response instanceof Response && in_array($response->status(), [403, 405, 501]);
            });

            if ($retries->isNotEmpty()) {
                $responses = $responses->replace($this->request($retries, 'get'));
            }

            foreach ($responses as $id => $response) {
                $this->recordCheck($id, $response);
            }
        }
    }

    private function request(Collection $links, string $method): Collection
    {
        $timeout = config('statamic.seo-pro.broken_links.check.timeout', 10);
        $userAgent = config('statamic.seo-pro.broken_links.check.user_agent', 'Mozilla/5.0 (compatible; SeoProLinkChecker/1.0; +https://statamic.com)');

        $responses = Http::pool(function (Pool $pool) use ($links, $method, $timeout, $userAgent): void {
            foreach ($links as $link) {
                $pool
                    ->as($link->id())
                    ->withMiddleware(app(PreventRequestsToPrivateAddresses::class))
                    ->withUserAgent($userAgent)
                    ->timeout($timeout)
                    ->connectTimeout(min($timeout, 5))
                    ->withOptions(['allow_redirects' => ['max' => 5]])
                    ->{$method}($link->url());
            }
        });

        return collect($responses);
    }

    private function recordCheck(string|int $id, Response|Throwable $response): void
    {
        if (! $externalLink = Facades\ExternalLink::find($id)) {
            return;
        }

        if ($response instanceof Response) {
            $ok = $response->successful();
            $externalLink->statusCode($response->status());
            $externalLink->error(null);
        } else {
            $ok = false;
            $externalLink->statusCode(null);
            $externalLink->error($this->errorFor($response));
        }

        $externalLink->checkedAt(now());
        $externalLink->nextCheckAt(now()->add($this->frequencyInterval()));

        if ($ok) {
            $externalLink
                ->brokenSince(null)
                ->notifiedAt(null);
        } elseif (! $externalLink->brokenSince()) {
            $externalLink->brokenSince(now());
        }

        $externalLink->save();
    }

    private function errorFor(Throwable $exception): string
    {
        $cause = $exception->getPrevious()?->getPrevious();

        if ($cause instanceof NonPublicRemoteUrlException) {
            return 'private_address';
        }

        if ($cause instanceof UnresolvableRemoteUrlException) {
            return 'host_not_found';
        }

        preg_match('/cURL error (\d+)/', $exception->getMessage(), $matches);

        return match ((int) ($matches[1] ?? 0)) {
            6 => 'host_not_found',
            7 => 'connection_refused',
            28 => 'timed_out',
            35, 51, 53, 58, 60 => 'ssl_error',
            default => 'unreachable',
        };
    }

    private function frequencyInterval(): CarbonInterval
    {
        $minutes = [
            'every_15_minutes' => 15,
            'every_30_minutes' => 30,
            'hourly' => 60,
            'every_6_hours' => 60 * 6,
            'every_12_hours' => 60 * 12,
            'daily' => 60 * 24,
            'weekly' => 60 * 24 * 7,
        ][config('statamic.seo-pro.broken_links.check.frequency', 'hourly')] ?? 60;

        return CarbonInterval::minutes($minutes);
    }
}
