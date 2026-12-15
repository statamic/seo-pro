<?php

namespace Statamic\SeoPro\Support;

/** @internal */
class HostResolver
{
    public function resolve(string $host): array
    {
        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return [...$ipv4, ...$ipv6];
    }
}
