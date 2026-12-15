<?php

namespace Statamic\SeoPro\BrokenLinks;

use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\GlobalVariablesDeleted;
use Statamic\Events\GlobalVariablesSaved;
use Statamic\Events\TermDeleted;
use Statamic\Events\TermSaved;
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
        ContentScanner::scan(
            type: 'entry',
            id: $event->entry->id(),
            values: $event->entry->data()->all(),
            site: $event->entry->locale(),
            blueprint: $event->entry->blueprint(),
        );
    }

    public function handleEntryDeleted(EntryDeleted $event): void
    {
        ContentScanner::removeReferences('entry', $event->entry->id(), $event->entry->locale());
    }

    public function handleTermSaved(TermSaved $event): void
    {
        $term = $event->term;
        $originalSlug = $term->getOriginal('slug');

        foreach ($term->localizations() as $localization) {
            ContentScanner::scan(
                type: 'term',
                id: $term->id(),
                values: $localization->data()->all(),
                site: $localization->locale(),
                blueprint: $localization->blueprint(),
            );

            if ($originalSlug !== null && $originalSlug !== $term->slug()) {
                ContentScanner::removeReferences('term', $term->taxonomyHandle().'::'.$originalSlug, $localization->locale());
            }
        }
    }

    public function handleTermDeleted(TermDeleted $event): void
    {
        $event->term->localizations()->each(function (LocalizedTerm $term): void {
            ContentScanner::removeReferences('term', $term->id(), $term->locale());
        });
    }

    public function handleGlobalVariablesSaved(GlobalVariablesSaved $event): void
    {
        ContentScanner::scan(
            type: 'global',
            id: $event->variables->handle(),
            values: $event->variables->data()->all(),
            site: $event->variables->locale(),
            blueprint: $event->variables->blueprint(),
        );
    }

    public function handleGlobalVariablesDeleted(GlobalVariablesDeleted $event): void
    {
        ContentScanner::removeReferences('global', $event->variables->handle(), $event->variables->locale());
    }
}
