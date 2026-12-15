<?php

namespace Statamic\SeoPro\BrokenLinks;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Statamic\SeoPro\Support\HostResolver;
use Statamic\SeoPro\Support\PrivateAddressException;
use Symfony\Component\HttpFoundation\IpUtils;

class PreventRequestsToPrivateAddresses
{
    /** @internal */
    public const array PRIVATE_RANGES = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::/96',
        '::/128',
        '::1/128',
        '::ffff:0:0/96',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '100::/64',
        '2001::/32',
        '2001:2::/48',
        '2001:db8::/32',
        '2002::/16',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    public function __construct(private HostResolver $resolver) {}

    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $host = trim($request->getUri()->getHost(), '[]');
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
            $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolver->resolve($host);

            if (empty($addresses)) {
                return Create::rejectionFor(new ConnectException("cURL error 6: Could not resolve host: {$host}", $request));
            }

            foreach ($addresses as $address) {
                if (IpUtils::checkIp($address, self::PRIVATE_RANGES)) {
                    return Create::rejectionFor(new PrivateAddressException($request, $address));
                }
            }

            $request = $request->withUri($request->getUri()->withHost(
                filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$host}]" : $host
            ));

            if (! filter_var($host, FILTER_VALIDATE_IP)) {
                $options['curl'][CURLOPT_RESOLVE] = [$this->pin($request, $addresses[0])];
            }

            $options['proxy'] = '';

            return $handler($request, $options);
        };
    }

    private function pin(RequestInterface $request, string $address): string
    {
        $uri = $request->getUri();
        $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);

        if (str_contains($address, ':')) {
            $address = "[{$address}]";
        }

        return "{$uri->getHost()}:{$port}:{$address}";
    }
}
