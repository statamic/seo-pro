<?php

namespace Statamic\SeoPro\Widgets;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Statamic\Contracts\Query\Builder;
use Statamic\Facades\Entry;
use Statamic\Facades\Term;
use Statamic\Facades\User;
use Statamic\SeoPro\Reporting\Report;
use Statamic\SeoPro\Reporting\Rule;
use Statamic\SeoPro\SiteDefaults\SiteDefaults;
use Statamic\Stache\Query\Builder as StacheBuilder;
use Statamic\Widgets\VueComponent;
use Statamic\Widgets\Widget;

class SeoProWidget extends Widget
{
    private const int STALE_AFTER_DAYS = 30;

    public function component()
    {
        if (! User::current()?->can('view seo reports')) {
            return;
        }

        return VueComponent::render('seo-pro-widget', [
            'icon' => File::get(__DIR__.'/../../resources/svg/nav-icon.svg'),
            'title' => $this->config('title', __('seo-pro::messages.seo_reports')),
            'reportsUrl' => cp_route('seo-pro.reports.index'),
            'createUrl' => cp_route('seo-pro.reports.create'),
            'showRules' => (bool) $this->config('show_rules', true),
            'report' => $this->report(),
        ]);
    }

    private function report(): ?array
    {
        if (! $report = Report::latestGenerated()) {
            return null;
        }

        if (is_null($score = $report->score())) {
            return null;
        }

        $isStale = $report->date()->addDays(self::STALE_AFTER_DAYS)->isPast();
        $rules = $this->rules($report);
        $openRules = $rules->reject(fn ($rule) => $rule['status'] === 'pass')->values();

        return [
            'url' => cp_route('seo-pro.reports.show', $report->id()),
            'score' => (int) round($score),
            'date' => $report->date()->timestamp,
            'isStale' => $isStale,
            'changeCount' => $isStale ? null : $this->changesSince($report),
            'ruleCount' => $rules->count(),
            'passedCount' => $rules->count() - $openRules->count(),
            'openRules' => $openRules,
        ];
    }

    private function rules(Report $report): Collection
    {
        $counts = $report->results();

        return $report->rules()->map(function (Rule $rule) use ($report, $counts) {
            $count = $counts[$rule->id()];

            $pageCount = match (true) {
                is_array($count) => ($count['failures'] ?? 0) + ($count['warnings'] ?? 0),
                is_int($count) => $count,
                default => null,
            };

            return [
                'handle' => $rule->id(),
                'label' => $rule->label(),
                'status' => $rule->status(),
                'badge' => $rule->validatesPages() && $pageCount !== null
                    ? trans_choice('seo-pro::messages.widget.pages', $pageCount, ['count' => $pageCount])
                    : __('seo-pro::messages.widget.site_wide'),
                'url' => $this->ruleUrl($report, $rule),
            ];
        });
    }

    private function ruleUrl(Report $report, Rule $rule): ?string
    {
        if ($rule->validatesPages()) {
            return cp_route('seo-pro.reports.show', $report->id()).'?rule='.$rule->id();
        }

        if ($rule->id() !== 'SiteName' || ! User::current()?->can('edit seo site defaults')) {
            return null;
        }

        return SiteDefaults::get()
            ->first(fn ($defaults) => empty(trim((string) ($defaults->augmented()['site_name'] ?? ''))))
            ?->editUrl() ?? cp_route('seo-pro.site-defaults.edit');
    }

    private function changesSince(Report $report): ?int
    {
        $queries = collect([Entry::query()->whereNull('redirect'), Term::query()]);

        $hasFlatFiles = $queries->contains(fn ($query) => $query instanceof StacheBuilder);

        if ($hasFlatFiles && ! config('statamic.system.track_last_update')) {
            return null;
        }

        return $queries->sum(function (Builder $query) use ($report) {
            $date = $query instanceof StacheBuilder
                ? $report->date()->timestamp
                : $report->date();

            return $query
                ->where('updated_at', '>', $date)
                ->count();
        });
    }
}
