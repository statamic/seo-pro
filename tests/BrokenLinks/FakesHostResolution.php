<?php

namespace Tests\BrokenLinks;

use Statamic\Support\RemoteUrlValidator;

trait FakesHostResolution
{
    protected function setUpFakesHostResolution(): void
    {
        $this->app->instance(RemoteUrlValidator::class, new RemoteUrlValidator(fn (string $host): array => match ($host) {
            'localhost', '127.1' => [['ip' => '127.0.0.1']],
            'internal.example.com' => [['ip' => '10.0.0.1']],
            'unknown.example.com' => [],
            default => [['ip' => '93.184.215.14']],
        }));
    }
}
