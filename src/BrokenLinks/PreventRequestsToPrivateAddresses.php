<?php

namespace Statamic\SeoPro\BrokenLinks;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Statamic\Exceptions\InvalidRemoteUrlException;
use Statamic\Support\RemoteUrlValidator;

class PreventRequestsToPrivateAddresses
{
    public function __construct(private RemoteUrlValidator $validator) {}

    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $uri = $request->getUri();
            $uri = $uri->withHost(idn_to_ascii($uri->getHost(), IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $uri->getHost());
            $request = $request->withUri($uri);

            try {
                $resolved = $this->validator->resolve((string) $uri->withUserInfo(''));
            } catch (InvalidRemoteUrlException $exception) {
                return Create::rejectionFor(new ConnectException($exception->getMessage(), $request, $exception));
            }

            $options['curl'][CURLOPT_RESOLVE] = [sprintf('%s:%d:%s', $resolved['host'], $resolved['port'], implode(',', $resolved['ips']))];
            $options['proxy'] = '';

            return $handler($request, $options);
        };
    }
}
