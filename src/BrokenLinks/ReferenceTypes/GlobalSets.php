<?php

namespace Statamic\SeoPro\BrokenLinks\ReferenceTypes;

use Statamic\Facades\GlobalSet;
use Statamic\Facades\User;
use Statamic\Fields\Blueprint;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\BrokenLinks\ReferenceType;

class GlobalSets extends ReferenceType
{
    protected static $handle = 'global';

    public function items(): iterable
    {
        foreach (GlobalSet::all() as $globalSet) {
            foreach ($globalSet->sites() as $site) {
                if ($variables = $globalSet->in($site)) {
                    yield $variables;
                }
            }
        }
    }

    public function find(Reference $reference): mixed
    {
        return GlobalSet::find($reference->id)?->in($reference->site);
    }

    public function id($variables): string
    {
        return $variables->handle();
    }

    public function values($variables): array
    {
        return $variables->data()->all();
    }

    public function site($variables): ?string
    {
        return $variables->locale();
    }

    public function blueprint($variables): ?Blueprint
    {
        return $variables->blueprint();
    }

    public function title($variables): ?string
    {
        return $variables->title();
    }

    public function editUrl($variables): ?string
    {
        return User::current()->can('edit', $variables) ? $variables->editUrl() : null;
    }
}
