<?php

namespace Tests\BrokenLinks;

use Statamic\SeoPro\Support\HostResolver;

trait FakesHostResolution
{
    protected function setUpFakesHostResolution(): void
    {
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            private array $hosts = [
                'localhost' => ['127.0.0.1'],
                '127.1' => ['127.0.0.1'],
                'internal.example.com' => ['10.0.0.1'],
                'unknown.example.com' => [],
            ];

            public function resolve(string $host): array
            {
                return $this->hosts[$host] ?? ['93.184.215.14'];
            }
        });
    }
}
