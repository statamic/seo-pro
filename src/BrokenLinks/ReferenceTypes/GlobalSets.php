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

    public function title(Reference $reference): ?string
    {
        return GlobalSet::find($reference->id)?->in($reference->site)?->title();
    }

    public function editUrl(Reference $reference): ?string
    {
        $variables = GlobalSet::find($reference->id)?->in($reference->site);

        return $variables && User::current()->can('edit', $variables) ? $variables->editUrl() : null;
    }
}
