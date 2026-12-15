<?php

namespace Statamic\SeoPro\BrokenLinks;

use Statamic\Support\Str;

class Reference
{
    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly string $site,
    ) {}

    public static function fromKey(string $key): self
    {
        return new self(
            type: Str::before($key, '::'),
            id: Str::of($key)
                ->after('::')
                ->beforeLast('::')
                ->toString(),
            site: Str::afterLast($key, '::'),
        );
    }

    public function key(): string
    {
        return "{$this->type}::{$this->id}::{$this->site}";
    }

    public function is(Reference $reference): bool
    {
        return $this->key() === $reference->key();
    }

    public function title(): ?string
    {
        return app(ReferenceTypes::class)
            ->find($this->type)
            ?->title($this);
    }

    public function editUrl(): ?string
    {
        return app(ReferenceTypes::class)
            ->find($this->type)
            ?->editUrl($this);
    }
}
