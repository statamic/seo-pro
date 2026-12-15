<?php

namespace Statamic\SeoPro\Actions;

use Statamic\Actions\Action;
use Statamic\Facades\Site;
use Statamic\SeoPro\BrokenLinks\CheckExternalLinks;
use Statamic\SeoPro\BrokenLinks\ExternalLink;

class RecheckLink extends Action
{
    protected $icon = 'sync';
    protected $confirm = false;

    public function visibleTo($item): bool
    {
        return $item instanceof ExternalLink;
    }

    public function authorize($user, $item): bool
    {
        return $user->can('view seo broken links')
            && $user->can('view', Site::get($item->site()));
    }

    public function buttonText()
    {
        /** @translation */
        return 'Recheck Link|Recheck :count Links';
    }

    public function run($items, $values)
    {
        $ids = $items
            ->map->id()
            ->all();

        CheckExternalLinks::dispatch($ids);

        if (config('queue.default') === 'sync') {
            return trans_choice('Link rechecked|Links rechecked', $items->count());
        }

        return trans_choice('Link queued for rechecking|Links queued for rechecking', $items->count());
    }
}
