<?php

namespace Statamic\SeoPro\Actions;

use Statamic\Actions\Action;
use Statamic\Contracts\Entries\Entry;
use Statamic\Contracts\Taxonomies\Term;
use Statamic\SeoPro\GetsSectionDefaults;
use Statamic\Support\Arr;

class CopyCampaignLink extends Action
{
    use GetsSectionDefaults;

    protected $icon = 'share-link';
    protected $runnable = false;
    protected $component = 'seo-pro-campaign-link-builder';

    public static function title()
    {
        return __('seo-pro::messages.campaign_link.title');
    }

    public function visibleTo($item)
    {
        return ($item instanceof Entry || $item instanceof Term)
            && Arr::get($this->context, 'view') === 'form'
            && $item->absoluteUrl()
            && $this->getSectionDefaults($item) !== false;
    }

    public function visibleToBulk($items)
    {
        return false;
    }

    public function authorize($user, $item)
    {
        return $user->can('view', $item);
    }

    public function toArray()
    {
        return [
            ...parent::toArray(),
            'url' => $this->items->first()?->absoluteUrl(),
        ];
    }
}
