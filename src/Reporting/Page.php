<?php

namespace Statamic\SeoPro\Reporting;

use Illuminate\Contracts\Support\Arrayable;
use Statamic\Facades\Entry;
use Statamic\Facades\Term;
use Statamic\SeoPro\Facades\Report as ReportFacade;
use Statamic\Support\Arr;
use Statamic\Support\Str;
use Statamic\Support\Traits\FluentlyGetsAndSets;

class Page implements Arrayable
{
    use FluentlyGetsAndSets;

    protected $id;
    protected $data;
    protected $report;
    protected $results;

    public function __construct($id, $data, Report $report)
    {
        $this->id = $id;
        $this->data = $data;
        $this->report = $report;
    }

    /** @deprecated Use results() instead. */
    public function setResults($results)
    {
        return $this->results($results);
    }

    public function report()
    {
        return $this->report;
    }

    public function results($results = null)
    {
        return $this
            ->fluentlyGetOrSet('results')
            ->args(func_get_args());
    }

    public function data()
    {
        return $this->data;
    }

    public function validate()
    {
        $results = [];

        foreach (Report::$rules as $class) {
            $rule = new $class;

            if (! $rule->validatesPages()) {
                continue;
            }

            $rule
                ->report($this->report())
                ->page($this)
                ->process();

            $results[$rule->id()] = $rule->save();
        }

        $this->results = $results;

        $this->save();

        return $this;
    }

    public function get($key)
    {
        return Arr::get($this->data, $key);
    }

    public function status()
    {
        if (! $this->results) {
            return 'pending';
        }

        $status = 'pass';

        foreach ($this->getRuleResults() as $result) {
            if ($result['status'] === 'warning') {
                $status = 'warning';
            }

            if ($result['status'] === 'fail') {
                return 'fail';
            }
        }

        return $status;
    }

    public function getRuleResults()
    {
        $results = collect();

        if (! $this->results) {
            return $results;
        }

        foreach ($this->results as $class => $array) {
            $class = "Statamic\\SeoPro\\Reporting\\Rules\\$class";

            if (! class_exists($class)) {
                continue;
            }

            $rule = new $class;

            if (! $rule->validatesPages()) {
                continue;
            }

            $rule
                ->page($this)
                ->load($array);

            $results[] = [
                'handle' => $rule->id(),
                'description' => $rule->description(),
                'status' => $rule->status(),
                'comment' => $rule->comment(),
                'actionable_pill' => $rule->actionablePill(),
            ];
        }

        return $results;
    }

    public function url()
    {
        return $this->get('canonical_url');
    }

    public function site()
    {
        return $this->get('site');
    }

    public function id()
    {
        return $this->id;
    }

    public function save()
    {
        ReportFacade::savePage($this);
    }

    public function fileData()
    {
        return [
            'id' => $this->id(),
            'data' => $this->data(),
            'results' => $this->results(),
        ];
    }

    public function model()
    {
        // A page is an entry or a term ("taxonomy::slug"). Only the matching repository is asked, so an
        // id whose content is gone is never handed on to repositories that expect another kind of id.
        return Str::contains($this->id, '::')
            ? Term::find($this->id)
            : Entry::find($this->id);
    }

    public function editUrl()
    {
        if (Str::startsWith($this->id, 'route:')) {
            return route('settings.edit', ['settings' => 'routes']);
        }

        return $this->model()?->editUrl();
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status(),
            'url' => $this->url(),
            'id' => $this->id(),
            'edit_url' => $this->editUrl(),
            'results' => $this->getRuleResults(),
        ];
    }
}
