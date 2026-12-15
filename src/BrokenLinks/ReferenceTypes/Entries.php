<?php

namespace Statamic\SeoPro\BrokenLinks\ReferenceTypes;

use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Fields\Blueprint;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\BrokenLinks\ReferenceType;

class Entries extends ReferenceType
{
    protected static $handle = 'entry';

    public function items(): iterable
    {
        return Entry::query()->lazy();
    }

    public function find(Reference $reference): mixed
    {
        return Entry::find($reference->id);
    }

    public function id($entry): string
    {
        return $entry->id();
    }

    public function values($entry): array
    {
        return $entry->data()->all();
    }

    public function site($entry): ?string
    {
        return $entry->locale();
    }

    public function blueprint($entry): ?Blueprint
    {
        return $entry->blueprint();
    }

    public function title($entry): ?string
    {
        return $entry->value('title');
    }

    public function editUrl($entry): ?string
    {
        return User::current()->can('edit', $entry) ? $entry->editUrl() : null;
    }
}
