<?php

namespace Statamic\SeoPro\Widgets;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Statamic\Contracts\Query\Builder;
use Statamic\Facades\Entry;
use Statamic\Facades\Term;
use Statamic\Facades\User;
use Statamic\SeoPro\Reporting\Report;
use Statamic\SeoPro\SiteDefaults\SiteDefaults;
use Statamic\Stache\Query\Builder as StacheBuilder;
use Statamic\Statamic;
use Statamic\Widgets\VueComponent;
use Statamic\Widgets\Widget;

class SeoProWidget extends Widget
{
    private const STALE_AFTER_DAYS = 30;

    private const RULE_LABELS = [
        'SiteName' => 'site_name',
        'UniqueTitleTag' => 'unique_title',
        'IdealTitleLength' => 'title_length',
        'UniqueMetaDescription' => 'unique_description',
        'IdealMetaDescriptionLength' => 'description_length',
        'NoUnderscoresInUrl' => 'no_underscores',
        'ThreeSegmentUrls' => 'three_segments',
    ];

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

        $data = $report->toArray();

        if (is_null($data['score'])) {
            return null;
        }

        $url = cp_route('seo-pro.reports.show', $report->id());
        $rules = $this->rules($report, $data['results'], $url);
        $openRules = $rules->reject(fn ($rule) => $rule['status'] === 'pass')->values();
        $passedCount = $rules->count() - $openRules->count();

        return [
            'url' => $url,
            'score' => (int) round($data['score']),
            'date' => __('seo-pro::messages.widget.date', ['date' => $this->localDate($report)->isoFormat('LL')]),
            'freshness' => $this->freshness($report),
            'rulesChecked' => trans_choice('seo-pro::messages.widget.rules_checked', $rules->count(), ['count' => $rules->count()]),
            'openRules' => $openRules,
            'passed' => $passedCount
                ? trans_choice('seo-pro::messages.widget.rules_passed', $passedCount, ['count' => $passedCount])
                : null,
        ];
    }

    private function rules(Report $report, array $results, string $reportUrl): Collection
    {
        $counts = $report->results() ?? [];

        return collect($results)->map(function (array $rule) use ($counts, $reportUrl) {
            $count = $counts[$rule['handle']] ?? null;

            $pageCount = match (true) {
                is_array($count) => ($count['failures'] ?? 0) + ($count['warnings'] ?? 0),
                is_int($count) => $count,
                default => null,
            };

            $label = self::RULE_LABELS[$rule['handle']] ?? null;

            return [
                'handle' => $rule['handle'],
                'label' => $label ? __('seo-pro::messages.widget.rules.'.$label) : strip_tags($rule['description']),
                'status' => $rule['status'],
                'badge' => $rule['is_filterable'] && $pageCount !== null
                    ? trans_choice('seo-pro::messages.widget.pages', $pageCount, ['count' => $pageCount])
                    : __('seo-pro::messages.widget.site_wide'),
                'url' => $this->ruleUrl($rule, $reportUrl),
            ];
        });
    }

    private function ruleUrl(array $rule, string $reportUrl): ?string
    {
        if ($rule['is_filterable']) {
            return $reportUrl.'?rule='.$rule['handle'];
        }

        if ($rule['handle'] !== 'SiteName' || ! User::current()?->can('edit seo site defaults')) {
            return null;
        }

        return SiteDefaults::get()
            ->first(fn ($defaults) => empty(trim((string) ($defaults->augmented()['site_name'] ?? ''))))
            ?->editUrl() ?? cp_route('seo-pro.site-defaults.edit');
    }

    private function localDate(Report $report): CarbonInterface
    {
        return $report->date()
            ->setTimezone(Statamic::displayTimezone())
            ->locale(app()->getLocale());
    }

    private function freshness(Report $report): array
    {
        $date = $this->localDate($report);
        $now = now()->setTimezone($date->getTimezone());
        $days = (int) max(0, $date->copy()->startOfDay()->diffInDays($now->copy()->startOfDay()));

        if ($days > self::STALE_AFTER_DAYS) {
            $ago = preg_replace('/(\d) /u', "$1\u{00A0}", $date->diffForHumans($now, [
                'syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW,
                'parts' => 1,
            ]));

            return [
                'stale' => true,
                'text' => __('seo-pro::messages.widget.age_stale', ['ago' => $ago]).' '.__('seo-pro::messages.widget.stale_detail'),
            ];
        }

        $time = $date->isoFormat(__('seo-pro::messages.widget.time_format'));

        $created = match ($days) {
            0 => __('seo-pro::messages.widget.fresh_today', ['time' => $time]),
            1 => __('seo-pro::messages.widget.fresh_yesterday', ['time' => $time]),
            default => trans_choice('seo-pro::messages.widget.age_days', $days, ['count' => $days]),
        };

        if (is_null($changeCount = $this->changesSince($report))) {
            return ['stale' => false, 'text' => $created];
        }

        return [
            'stale' => false,
            'text' => $created.' '.trans_choice('seo-pro::messages.widget.changes', $changeCount, ['count' => $changeCount]),
        ];
    }

    private function changesSince(Report $report): ?int
    {
        if (! config('statamic.system.track_last_update')) {
            return null;
        }

        return $this->countEditedSince(Entry::query()->whereNull('redirect'), $report)
            + $this->countEditedSince(Term::query(), $report);
    }

    private function countEditedSince(Builder $query, Report $report): int
    {
        $date = $query instanceof StacheBuilder
            ? $report->date()->timestamp
            : $report->date();

        return $query
            ->where('updated_at', '>', $date)
            ->count();
    }
}
