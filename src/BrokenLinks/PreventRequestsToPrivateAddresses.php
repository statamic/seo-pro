<?php

namespace Statamic\SeoPro\BrokenLinks;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpFoundation\IpUtils;

class PreventRequestsToPrivateAddresses
{
    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $uri = $request->getUri();
            $host = trim($uri->getHost(), '[]');
            $addresses = $this->resolve($host);

            if (empty($addresses)) {
                return Create::rejectionFor(new ConnectException("cURL error 6: Could not resolve host: {$host}", $request));
            }

            foreach ($addresses as $address) {
                if (IpUtils::isPrivateIp($address)) {
                    return Create::rejectionFor(new PrivateAddressException($request, $address));
                }
            }

            if (! filter_var($host, FILTER_VALIDATE_IP)) {
                $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);
                $address = str_contains($addresses[0], ':') ? "[{$addresses[0]}]" : $addresses[0];

                $options['curl'][CURLOPT_RESOLVE] = ["{$host}:{$port}:{$address}"];
            }

            return $handler($request, $options);
        };
    }

    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return [...$ipv4, ...$ipv6];
    }
}
