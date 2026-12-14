<?php

namespace Statamic\SeoPro\Reporting\Rules;

use Statamic\Facades\Blink;
use Statamic\SeoPro\Reporting\Rule;

class UniqueMetaDescription extends Rule
{
    use Concerns\DeductsPointsForFailingPages;
    use Concerns\FailsWhenPagesDontPass;

    /**
     * Number of pages with this page's meta description.
     */
    protected $count;

    public function label(): string
    {
        return __('seo-pro::messages.rules.unique_description_label');
    }

    public function actionablePill()
    {
        return __('seo-pro::messages.rules.unique_description_actionable_pill');
    }

    public function siteDescription()
    {
        return __('seo-pro::messages.rules.unique_description_site');
    }

    public function pageDescription()
    {
        return __('seo-pro::messages.rules.unique_description_page');
    }

    public function siteFailingComment()
    {
        return __('seo-pro::messages.rules.unique_description_site_failing', ['count' => $this->failures]);
    }

    public function pageFailingComment()
    {
        return __('seo-pro::messages.rules.unique_description_page_failing', [
            'count' => $this->count,
            'description' => $this->metaDescription(),
        ]);
    }

    public function pagePassingComment()
    {
        return $this->metaDescription();
    }

    public function processPage()
    {
        if (blank($this->metaDescription())) {
            $this->count = 0;

            return;
        }

        $this->count = $this
            ->groupAllPagesByDescription()
            ->get($this->metaDescription())
            ->count();
    }

    protected function groupAllPagesByDescription()
    {
        $site = $this->page->site();

        return Blink::once('seo-pro-report-'.$this->report->id().'-page-descriptions-grouped-'.$site, function () use ($site) {
            return $this->page->report()->pages()
                ->filter(fn ($page) => $page->site() === $site)
                ->mapToGroups(function ($page) {
                    return [$page->get('description') => $page->id()];
                });
        });
    }

    public function savePage()
    {
        return $this->count;
    }

    public function loadPage($data)
    {
        $this->count = $data;
    }

    public function pageStatus()
    {
        return $this->count <= 1 ? 'pass' : 'fail';
    }

    protected function metaDescription()
    {
        return $this->page->get('description');
    }

    protected function points()
    {
        return 1;
    }
}
