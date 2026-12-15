<?php

namespace Statamic\SeoPro\BrokenLinks;

use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\GlobalVariablesDeleted;
use Statamic\Events\GlobalVariablesSaved;
use Statamic\Events\TermDeleted;
use Statamic\Events\TermSaved;
use Statamic\SeoPro\BrokenLinks\ReferenceTypes\Entries;
use Statamic\SeoPro\BrokenLinks\ReferenceTypes\GlobalSets;
use Statamic\SeoPro\BrokenLinks\ReferenceTypes\Terms;
use Statamic\Taxonomies\LocalizedTerm;

class ContentSubscriber
{
    private array $events = [
        EntrySaved::class => 'handleEntrySaved',
        EntryDeleted::class => 'handleEntryDeleted',
        TermSaved::class => 'handleTermSaved',
        TermDeleted::class => 'handleTermDeleted',
        GlobalVariablesSaved::class => 'handleGlobalVariablesSaved',
        GlobalVariablesDeleted::class => 'handleGlobalVariablesDeleted',
    ];

    public function subscribe($events): void
    {
        foreach ($this->events as $event => $method) {
            $events->listen($event, self::class.'@'.$method);
        }
    }

    public function handleEntrySaved(EntrySaved $event): void
    {
        Entries::scan($event->entry);
    }

    public function handleEntryDeleted(EntryDeleted $event): void
    {
        Entries::removeReferences($event->entry);
    }

    public function handleTermSaved(TermSaved $event): void
    {
        $term = $event->term;
        $originalSlug = $term->getOriginal('slug');
        $slugChanged = $originalSlug !== null && $originalSlug !== $term->slug();

        foreach ($term->localizations() as $localization) {
            Terms::scan($localization);

            if ($slugChanged) {
                ContentScanner::removeReferences(Terms::handle(), $term->taxonomyHandle().'::'.$originalSlug, $localization->locale());
            }
        }
    }

    public function handleTermDeleted(TermDeleted $event): void
    {
        $event->term->localizations()->each(function (LocalizedTerm $term): void {
            Terms::removeReferences($term);
        });
    }

    public function handleGlobalVariablesSaved(GlobalVariablesSaved $event): void
    {
        GlobalSets::scan($event->variables);
    }

    public function handleGlobalVariablesDeleted(GlobalVariablesDeleted $event): void
    {
        GlobalSets::removeReferences($event->variables);
    }
}
