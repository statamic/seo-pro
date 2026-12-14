<?php

namespace Statamic\SeoPro\Reporting;

use Carbon\Carbon;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Statamic\Facades\Entry;
use Statamic\Facades\File;
use Statamic\Facades\Term;
use Statamic\SeoPro\Facades\Report as ReportFacade;
use Statamic\SeoPro\Reporting\File\ReportRepository as FileReportRepository;
use Statamic\Support\Traits\FluentlyGetsAndSets;

class Report implements Arrayable, Jsonable
{
    use FluentlyGetsAndSets;

    const GENERATING_CACHE_KEY_SUFFIX = 'generating';
    const CONTENT_CACHE_KEY_SUFFIX = 'content';
    const PAGES_CACHE_KEY_SUFFIX = 'pages';
    const TO_ARRAY_CACHE_KEY_SUFFIX = 'to-array';

    protected $id;
    protected $raw;
    protected $pages;
    protected $pagesCrawled;
    protected $pagesActionable;
    protected $results;
    protected $date;
    protected $score;

    public static $rules = [
        Rules\SiteName::class,
        Rules\UniqueTitleTag::class,
        Rules\IdealTitleLength::class,
        Rules\UniqueMetaDescription::class,
        Rules\IdealMetaDescriptionLength::class,
        Rules\NoUnderscoresInUrl::class,
        Rules\ThreeSegmentUrls::class,
    ];

    public static function create($id = null)
    {
        return (new static)->id($id);
    }

    /** @deprecated Save the report and use id() instead. */
    public static function nextId()
    {
        return (static::latest()?->id() ?? 0) + 1;
    }

    /** @deprecated Use id() instead. */
    public function setId($id)
    {
        return $this->id($id);
    }

    public function id($id = null)
    {
        return $this
            ->fluentlyGetOrSet('id')
            ->setter(fn ($id) => $id ? (int) $id : null)
            ->args(func_get_args());
    }

    public function date()
    {
        return Carbon::parse($this->date);
    }

    public function queueGenerate()
    {
        if (! $this->id()) {
            $this->save();
        }

        if ($this->isGenerating()) {
            return $this;
        }

        $this->clearCaches();

        Cache::put($this->cacheKey(static::GENERATING_CACHE_KEY_SUFFIX), true);

        Artisan::queue('statamic:seo-pro:generate-report', ['--report' => $this->id()]);

        return $this;
    }

    protected function isPending()
    {
        return $this->status() === 'pending';
    }

    protected function isGenerating()
    {
        return Cache::has($this->cacheKey(static::GENERATING_CACHE_KEY_SUFFIX));
    }

    public function generate()
    {
        $this->save();

        // The last chunk will trigger a `finalize()` call on our report,
        // which is important when chunks are being run asyncronously.
        $this
            ->chunks()
            ->each(fn ($chunk) => $chunk->queueGenerate());

        return $this;
    }

    protected function hasRemainingChunks()
    {
        return ReportFacade::hasChunks($this);
    }

    protected function chunks()
    {
        return $this
            ->allContent()
            ->chunk(config('statamic.seo-pro.reports.queue_chunk_size', 1000))
            ->map(function ($chunk, $id) {
                return app()
                    ->makeWith(Chunk::class, [
                        'id' => $id + 1,
                        'contentIds' => $chunk->map->id()->values()->all(),
                        'report' => $this,
                    ])
                    ->save();
            });
    }

    public function finalize()
    {
        ReportFacade::deleteChunks($this);

        $this
            ->withPages()
            ->validatePages()
            ->validateSite();

        // Cache the pages for first load, since we already have them in memory here.
        Cache::put($this->cacheKey(static::PAGES_CACHE_KEY_SUFFIX), $this->pages());

        // Clear generating status before saving!
        Cache::forget($this->cacheKey(static::GENERATING_CACHE_KEY_SUFFIX));

        return $this->save();
    }

    protected function validatePages()
    {
        $this
            ->pages()
            ->each(fn ($page) => $page->validate());

        return $this;
    }

    protected function validateSite()
    {
        $results = [];

        foreach (static::$rules as $class) {
            $rule = new $class;

            $rule
                ->report($this)
                ->process();

            $results[$rule->id()] = $rule->save();
        }

        $this->results = $results;

        return $this;
    }

    public function pagesCrawled()
    {
        if ($this->pagesCrawled) {
            return $this->pagesCrawled;
        }

        return $this->pagesCrawled = $this->pages()?->count();
    }

    public function pagesActionable()
    {
        if ($this->pagesActionable) {
            return $this->pagesActionable;
        }

        return $this->pagesActionable = $this->pages()
            ?->filter(fn ($page) => in_array($page->status(), ['warning', 'fail']))
            ?->count();
    }

    public function results()
    {
        return $this->results;
    }

    public function toArray()
    {
        if ($this->isGenerated() && $array = Cache::get($this->cacheKey(static::TO_ARRAY_CACHE_KEY_SUFFIX))) {
            return $array;
        }

        $array = [
            'id' => $this->id(),
            'date' => $this->date()->timestamp,
            'status' => $this->status(),
            'score' => $this->score(),
            'pages_crawled' => $this->pagesCrawled(),
            'pages_actionable' => $this->pagesActionable(),
            'results' => $this->resultsToArray(),
        ];

        if ($this->isGenerated() && $this->pages() && $this->pages()->isNotEmpty()) {
            $array['pages'] = $this->pages()->map->toArray();

            Cache::put($this->cacheKey(static::TO_ARRAY_CACHE_KEY_SUFFIX), $array);
        }

        return $array;
    }

    protected function resultsToArray()
    {
        return $this->rules()
            ->map(fn (Rule $rule) => [
                'handle' => $rule->id(),
                'is_filterable' => $rule->validatesPages(),
                'description' => $rule->description(),
                'status' => $rule->status(),
                'comment' => $rule->comment(),
            ])
            ->all();
    }

    public function rules(): Collection
    {
        return collect($this->results())
            ->map(function ($result, string $handle) {
                $class = "Statamic\\SeoPro\\Reporting\\Rules\\$handle";

                if (! class_exists($class)) {
                    return null;
                }

                $rule = (new $class)->report($this);

                $rule->load($result);

                return $rule;
            })
            ->filter()
            ->values();
    }

    public function toJson($options = 0)
    {
        return json_encode($this->toArray());
    }

    public function pages()
    {
        if ($this->isGenerated() && $pages = Cache::get($this->cacheKey(static::PAGES_CACHE_KEY_SUFFIX))) {
            return $pages;
        }

        return $this->pages;
    }

    public function withPages($preferCache = false)
    {
        if ($preferCache && $this->pages() && $this->pages()->isNotEmpty()) {
            return $this;
        }

        $this->pages = ReportFacade::pages($this)
            ->sortBy
            ->url()
            ->values();

        if ($this->isGenerated()) {
            Cache::put($this->cacheKey(static::PAGES_CACHE_KEY_SUFFIX), $this->pages);
        }

        return $this;
    }

    public function data()
    {
        return $this->withPages(true)->toArray();
    }

    public function generateIfNecessary(): self
    {
        if ($this->isGenerating()) {
            return $this;
        }

        if ($this->isPending()) {
            return $this->queueGenerate();
        }

        if ($this->isLegacyReport()) {
            return $this->updateLegacyReport();
        }

        return $this;
    }

    public static function all()
    {
        return ReportFacade::all();
    }

    public static function latest()
    {
        return ReportFacade::latest();
    }

    public static function latestGenerated()
    {
        return static::all()->filter(fn ($report) => $report->isGenerated())->first();
    }

    public static function find($id)
    {
        return ReportFacade::find($id);
    }

    public function fresh()
    {
        return static::find($this->id());
    }

    /** @deprecated Use Report::find() instead. */
    public function exists()
    {
        return $this->id() && $this->fresh() !== null;
    }

    /** @deprecated Use Report::find() instead. */
    public function load()
    {
        if ($this->id() && $report = $this->fresh()) {
            return $this->hydrate($report->raw);
        }
    }

    public function save()
    {
        $this->date ??= now()->timestamp;

        $this->raw = $this->fileData();

        ReportFacade::save($this);

        static::deleteOldReports();

        return $this;
    }

    public function delete()
    {
        ReportFacade::delete($this);

        return $this->clearCaches();
    }

    /** @deprecated Only applicable to file reports. */
    public function parentFolder()
    {
        return app(FileReportRepository::class)->reportDirectory($this->id());
    }

    /** @deprecated Only applicable to file reports. */
    public function chunksFolder()
    {
        return app(FileReportRepository::class)->chunksDirectory($this->id());
    }

    /** @deprecated Only applicable to file reports. */
    public function path()
    {
        return app(FileReportRepository::class)->reportPath($this->id());
    }

    /** @deprecated The file repository creates directories when saving reports. */
    public static function preparePath($path = null)
    {
        $directory = app(FileReportRepository::class)->directory();
        $path = $path ? $directory.'/'.$path : $directory;

        if (! File::exists($path)) {
            File::makeDirectory($path);
        }

        return $path;
    }

    public function fileData()
    {
        return [
            'date' => $this->date ?? now()->timestamp,
            'status' => $this->status(),
            'score' => $this->score(),
            'pages_crawled' => $this->pagesCrawled(),
            'pages_actionable' => $this->pagesActionable(),
            'results' => $this->results,
        ];
    }

    public function hydrate(array $raw)
    {
        $this->raw = $raw;

        $this->date = $this->raw['date'];
        $this->results = $this->raw['results'];
        $this->score = $this->raw['score'] ?? null;
        $this->pagesCrawled = $this->raw['pages_crawled'] ?? null;
        $this->pagesActionable = $this->raw['pages_actionable'] ?? null;

        return $this;
    }

    public function status()
    {
        if ($this->isGenerating()) {
            return 'generating';
        }

        $results = $this->resultsToArray();

        if (empty($results)) {
            return 'pending';
        }

        $status = 'pass';

        foreach ($results as $result) {
            if ($result['status'] === 'warning') {
                $status = 'warning';
            }

            if ($result['status'] === 'fail') {
                return 'fail';
            }
        }

        return $status;
    }

    public function isGenerated()
    {
        return ! in_array($this->status(), ['pending', 'generating']);
    }

    public function score()
    {
        if (! $this->isGenerated()) {
            return null;
        }

        if ($this->isLegacyReport()) {
            return $this->score;
        }

        if ($this->score) {
            return $this->score;
        }

        $this->generateScore();

        return $this->score;
    }

    protected function generateScore()
    {
        $demerits = 0;
        $maxPoints = 0;

        if (! $this->results) {
            return 0;
        }

        foreach ($this->results as $class => $result) {
            $class = "Statamic\\SeoPro\\Reporting\\Rules\\$class";
            $rule = new $class;
            $rule
                ->report($this)
                ->load($result);

            $maxPoints += $rule->maxPoints();
            $demerits += $rule->demerits();
        }

        $score = ($maxPoints - $demerits) / $maxPoints * 100;

        $this->score = round($score);

        return $this;
    }

    protected function allContent()
    {
        $content = collect()
            ->merge(Entry::all()->whereNull('redirect'))
            ->merge(Term::all())
            ->keyBy
            ->id();

        // Cache this for use when generating chunks of pages in the queue by other processes.
        Cache::put($this->cacheKey(static::CONTENT_CACHE_KEY_SUFFIX), $content);

        return $content;
    }

    public function cacheKey($name)
    {
        return 'seo-pro-report-'.$this->id().'-'.$name;
    }

    public function clearCaches()
    {
        Cache::forget($this->cacheKey(static::GENERATING_CACHE_KEY_SUFFIX));
        Cache::forget($this->cacheKey(static::CONTENT_CACHE_KEY_SUFFIX));
        Cache::forget($this->cacheKey(static::PAGES_CACHE_KEY_SUFFIX));
        Cache::forget($this->cacheKey(static::TO_ARRAY_CACHE_KEY_SUFFIX));

        return $this;
    }

    public function isLegacyReport()
    {
        return $this->isGenerated() && ! array_key_exists('score', $this->raw ?? []);
    }

    public function updateLegacyReport()
    {
        return $this
            ->withPages(false)
            ->generateScore()
            ->save()
            ->fresh()
            ->withPages();
    }

    public static function deleteOldReports()
    {
        $keep = config('statamic.seo-pro.reports.keep_recent');

        if (! is_int($keep)) {
            return false;
        }

        static::all()->slice($keep)->each->delete();

        return true;
    }
}
