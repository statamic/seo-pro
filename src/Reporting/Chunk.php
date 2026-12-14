<?php

namespace Statamic\SeoPro\Reporting;

use Illuminate\Support\Facades\Cache;
use Statamic\Facades\Data;
use Statamic\SeoPro\Cascade;
use Statamic\SeoPro\Facades\Report as ReportFacade;
use Statamic\SeoPro\GetsSectionDefaults;
use Statamic\SeoPro\SiteDefaults\SiteDefaults;

class Chunk
{
    use GetsSectionDefaults;

    public $id;
    public $contentIds;
    public $report;

    public function __construct($id, $contentIds, Report $report)
    {
        $this->id = $id;
        $this->contentIds = $contentIds;
        $this->report = $report;
    }

    public function id()
    {
        return $this->id;
    }

    public function contentIds()
    {
        return $this->contentIds;
    }

    public function report()
    {
        return $this->report;
    }

    public function save()
    {
        ReportFacade::saveChunk($this);

        return $this;
    }

    public function fileData()
    {
        return [
            'ids' => $this->contentIds(),
        ];
    }

    public function queueGenerate()
    {
        $ids = $this->contentIds;

        dispatch(function () use ($ids) {
            $this->generate($ids);
        });
    }

    protected function generate($ids)
    {
        if (ReportFacade::hasChunk($this)) {
            $content = Cache::get($this->report->cacheKey(Report::CONTENT_CACHE_KEY_SUFFIX));

            foreach ($ids as $id) {
                $this->createPage($content[$id] ?? Data::find($id))?->save();
            }
        }

        Cache::lock($this->report->cacheKey('chunks'), 300)
            ->block(5, function () {
                ReportFacade::deleteChunk($this);

                if ($this->wasLastChunk() && $this->report->fresh()?->isGenerated() === false) {
                    $this->report->finalize();
                }
            });
    }

    protected function wasLastChunk()
    {
        return ! ReportFacade::hasChunks($this->report);
    }

    protected function createPage($content)
    {
        if ($content->value('seo') === false || is_null($content->uri())) {
            return;
        }

        $data = (new Cascade)
            ->withSiteDefaults(SiteDefaults::in($content->locale())->augmented())
            ->withSectionDefaults($this->getAugmentedSectionDefaults($content))
            ->with($content->augmentedValue('seo')->value())
            ->withCurrent($content)
            ->get();

        $data['site'] = $content->locale();

        return new Page($content->id(), $data, $this->report);
    }
}
