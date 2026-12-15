<?php

namespace Statamic\SeoPro\BrokenLinks;

use Exception;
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
        $type = app(static::class);

        ContentScanner::scan(
            type: static::handle(),
            id: $type->id($item),
            values: $type->values($item),
            site: $type->site($item),
            blueprint: $type->blueprint($item),
        );
    }

    public static function removeReferences($item): void
    {
        $type = app(static::class);

        ContentScanner::removeReferences(static::handle(), $type->id($item), $type->site($item));
    }

    abstract public function items(): iterable;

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

    abstract public function title(Reference $reference): ?string;

    abstract public function editUrl(Reference $reference): ?string;
}
