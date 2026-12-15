<?php

namespace Statamic\SeoPro\BrokenLinks\ReferenceTypes;

use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Facades\User;
use Statamic\Fields\Blueprint;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\BrokenLinks\ReferenceType;

class Terms extends ReferenceType
{
    protected static $handle = 'term';

    public function items(): iterable
    {
        foreach (Taxonomy::all() as $taxonomy) {
            foreach ($taxonomy->sites() as $site) {
                yield from Term::query()
                    ->where('taxonomy', $taxonomy->handle())
                    ->where('site', $site)
                    ->lazy();
            }
        }
    }

    public function id($term): string
    {
        return $term->id();
    }

    public function values($term): array
    {
        return $term->data()->all();
    }

    public function site($term): ?string
    {
        return $term->locale();
    }

    public function blueprint($term): ?Blueprint
    {
        return $term->blueprint();
    }

    public function title(Reference $reference): ?string
    {
        return Term::find($reference->id)?->in($reference->site)?->title();
    }

    public function editUrl(Reference $reference): ?string
    {
        $term = Term::find($reference->id)?->in($reference->site);

        return $term && User::current()->can('edit', $term) ? $term->editUrl() : null;
    }
}
