<?php

namespace Statamic\SeoPro\BrokenLinks;

use Illuminate\Support\Collection;
use InvalidArgumentException;

class ReferenceTypes
{
    private array $types = [];

    public function register(string $class): void
    {
        $handle = $class::handle();

        if (str_contains($handle, '::')) {
            throw new InvalidArgumentException("Reference type handle [{$handle}] cannot contain [::].");
        }

        if (isset($this->types[$handle])) {
            throw new InvalidArgumentException("Reference type [{$handle}] is already registered.");
        }

        $this->types[$handle] = $class;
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
