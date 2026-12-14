<?php

namespace Statamic\SeoPro\Reporting\Rules;

use Statamic\Facades\Blink;
use Statamic\SeoPro\Reporting\Rule;

class UniqueTitleTag extends Rule
{
    use Concerns\DeductsPointsForFailingPages;
    use Concerns\FailsWhenPagesDontPass;

    /**
     * Number of pages with this page's title.
     */
    protected $count;

    public function label(): string
    {
        return __('seo-pro::messages.rules.unique_title_label');
    }

    public function actionablePill()
    {
        return __('seo-pro::messages.rules.unique_title_actionable_pill');
    }

    public function siteDescription()
    {
        return __('seo-pro::messages.rules.unique_title_site');
    }

    public function pageDescription()
    {
        return __('seo-pro::messages.rules.unique_title_page');
    }

    public function siteFailingComment()
    {
        return __('seo-pro::messages.rules.unique_title_site_failing', ['count' => $this->failures]);
    }

    public function pageFailingComment()
    {
        return __('seo-pro::messages.rules.unique_title_page_failing', [
            'count' => $this->count,
            'title' => $this->title(),
        ]);
    }

    public function pagePassingComment()
    {
        return $this->title();
    }

    public function processPage()
    {
        if (blank($this->title())) {
            $this->count = 0;

            return;
        }

        $this->count = $this
            ->groupAllPagesByTitle()
            ->get($this->title())
            ->count();
    }

    protected function groupAllPagesByTitle()
    {
        $site = $this->page->site();

        return Blink::once('seo-pro-report-'.$this->report->id().'-page-titles-grouped-'.$site, function () use ($site) {
            return $this->page->report()->pages()
                ->filter(fn ($page) => $page->site() === $site)
                ->mapToGroups(function ($page) {
                    return [$page->get('title') => $page->id()];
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

    protected function title()
    {
        return $this->page->get('title');
    }

    protected function points()
    {
        return 2;
    }
}
