<?php

namespace Statamic\SeoPro\BrokenLinks;

use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\RequestInterface;

class PrivateAddressException extends ConnectException
{
    public function __construct(RequestInterface $request, string $address)
    {
        parent::__construct("Refused to request [{$request->getUri()}] because it resolves to the private address [{$address}].", $request);
    }
}
