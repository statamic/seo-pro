<?php

namespace Statamic\SeoPro\BrokenLinks;

use Exception;
use Statamic\Facades\Site;
use Statamic\Fields\Blueprint;

abstract class ReferenceType
{
    protected static $handle;

    public static function register(): void
    {
        app(ReferenceTypes::class)->register(static::class);
    }

    public static function handle(): string
    {
        if (static::$handle) {
            return static::$handle;
        }

        throw new Exception('Reference type handle not defined.');
    }

    public static function scan($item): void
    {
        if (! config('statamic.seo-pro.broken_links.enabled', false)) {
            return;
        }

        $type = app(static::class);
        $reference = $type->reference($item);

        ContentScanner::scan(
            type: $reference->type,
            id: $reference->id,
            values: $type->values($item),
            site: $reference->site,
            blueprint: $type->blueprint($item),
        );
    }

    public static function removeReferences($item): void
    {
        $reference = app(static::class)->reference($item);

        ContentScanner::removeReferences($reference->type, $reference->id, $reference->site);
    }

    public function reference($item): Reference
    {
        return new Reference(
            type: static::handle(),
            id: $this->id($item),
            site: $this->site($item) ?? Site::default()->handle(),
        );
    }

    abstract public function items(): iterable;

    abstract public function find(Reference $reference): mixed;

    abstract public function id($item): string;

    abstract public function values($item): array;

    public function site($item): ?string
    {
        return null;
    }

    public function blueprint($item): ?Blueprint
    {
        return null;
    }

    abstract public function title($item): ?string;

    abstract public function editUrl($item): ?string;
}
