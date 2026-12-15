<?php

namespace Statamic\SeoPro\Support;

use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\RequestInterface;

/** @internal */
class PrivateAddressException extends ConnectException
{
    public function __construct(RequestInterface $request, string $address)
    {
        parent::__construct("Refused to request [{$request->getUri()}] because it resolves to the private address [{$address}].", $request);
    }
}
