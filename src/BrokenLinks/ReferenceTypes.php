<?php

namespace Statamic\SeoPro\BrokenLinks;

use Illuminate\Support\Collection;

class ReferenceTypes
{
    private array $types = [];

    public function register(string $class): void
    {
        $this->types[$class::handle()] = $class;
    }

    public function all(): Collection
    {
        return collect($this->types)->map(fn (string $class): ReferenceType => app($class));
    }

    public function find(string $handle): ?ReferenceType
    {
        return isset($this->types[$handle]) ? app($this->types[$handle]) : null;
    }
}
