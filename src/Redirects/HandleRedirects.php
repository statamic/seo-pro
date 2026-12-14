<?php

namespace Statamic\SeoPro\Redirects;

use Illuminate\Http\Request;
use Statamic\Facades\Data;
use Statamic\Facades\Site;
use Statamic\SeoPro\Facades\Redirect as RedirectFacade;
use Statamic\Sites\Site as SiteInstance;
use Statamic\Statamic;
use Statamic\Support\Str;
use Throwable;

class HandleRedirects
{
    public function __invoke(Request $request)
    {
        if (Statamic::isCpRoute() || Statamic::isApiRoute()) {
            return;
        }

        $site = Site::findByUrl($request->getUri()) ?? Site::default();
        $path = $this->stripSitePrefix($request->getPathInfo(), $site);

        if (! $redirect = $this->findRedirect($path, $site->handle())) {
            $this->recordError($path, $site->handle());

            return;
        }

        $destination = $this->resolveDestination($redirect, $path, $request);

        if ($this->redirectsToItself($destination, $request)) {
            return;
        }

        if (config('statamic.seo-pro.redirects.track_hits', true)) {
            RecordRedirectHit::dispatch($redirect->id());
        }

        return redirect($destination, $redirect->responseCode());
    }

    private function stripSitePrefix(string $requestPath, SiteInstance $site): string
    {
        $sitePrefix = rtrim(parse_url($site->url(), PHP_URL_PATH) ?? '', '/');

        if ($sitePrefix && Str::startsWith($requestPath, $sitePrefix)) {
            $requestPath = Str::removeLeft($requestPath, $sitePrefix);
        }

        return $requestPath ?: '/';
    }

    private function findRedirect(string $path, string $siteHandle): ?Redirect
    {
        return $this->findExactMatch($path, $siteHandle)
            ?? $this->findWildcardMatch($path, $siteHandle);
    }

    private function findExactMatch(string $path, string $siteHandle): ?Redirect
    {
        return RedirectFacade::query()
            ->whereIn('source', $this->sourceVariations($path))
            ->where('site', $siteHandle)
            ->where('enabled', true)
            ->first();
    }

    private function sourceVariations(string $path): array
    {
        if ($path === '/') {
            return ['/'];
        }

        $withoutTrailingSlash = rtrim($path, '/');

        return [$withoutTrailingSlash, $withoutTrailingSlash.'/'];
    }

    private function findWildcardMatch(string $path, string $siteHandle): ?Redirect
    {
        return RedirectFacade::query()
            ->where('site', $siteHandle)
            ->where('enabled', true)
            ->where('source', 'LIKE', '%*%')
            ->get()
            ->first(fn (Redirect $redirect) => WildcardUrlMatcher::match($redirect->source(), $path) !== null);
    }

    private function recordError(string $path, string $siteHandle): void
    {
        if (! config('statamic.seo-pro.redirects.errors.enabled')) {
            return;
        }

        try {
            RecordError::dispatch($path, $siteHandle)
                ->afterResponse($this->usingDeferredQueueDriver());
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function usingDeferredQueueDriver(): bool
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');

        return in_array($driver, ['deferred', 'background']);
    }

    private function resolveDestination(Redirect $redirect, string $path, Request $request): string
    {
        $destination = $redirect->destination();

        if ($redirect->usesWildcard()) {
            $captures = WildcardUrlMatcher::match($redirect->source(), $path);
            $destination = WildcardUrlMatcher::resolveDestination($destination, $captures);
        }

        if (Str::startsWith($destination, 'entry::') && $data = Data::find($destination)) {
            $destination = $data->absoluteUrl();
        }

        if ($request->getQueryString() && config('statamic.seo-pro.redirects.preserve_query_string')) {
            $separator = str_contains($destination, '?') ? '&' : '?';
            $destination .= $separator.$request->getQueryString();
        }

        return $destination;
    }

    private function redirectsToItself(string $destination, Request $request): bool
    {
        return Str::of(url($destination))
            ->before('?')
            ->rtrim('/')
            ->exactly($request->url());
    }
}
