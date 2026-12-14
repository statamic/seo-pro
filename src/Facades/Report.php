<?php

namespace Statamic\SeoPro\Facades;

use Illuminate\Support\Facades\Facade;
use Statamic\SeoPro\Reporting\Chunk;
use Statamic\SeoPro\Reporting\Page;
use Statamic\SeoPro\Reporting\ReportRepository;

/**
 * @method static \Illuminate\Support\Collection all()
 * @method static null|\Statamic\SeoPro\Reporting\Report find($id)
 * @method static null|\Statamic\SeoPro\Reporting\Report latest()
 * @method static void save(\Statamic\SeoPro\Reporting\Report $report)
 * @method static void delete(\Statamic\SeoPro\Reporting\Report $report)
 * @method static \Illuminate\Support\Collection pages(\Statamic\SeoPro\Reporting\Report $report)
 * @method static void savePage(Page $page)
 * @method static void saveChunk(Chunk $chunk)
 * @method static bool hasChunk(Chunk $chunk)
 * @method static void deleteChunk(Chunk $chunk)
 * @method static bool hasChunks(\Statamic\SeoPro\Reporting\Report $report)
 * @method static void deleteChunks(\Statamic\SeoPro\Reporting\Report $report)
 *
 * @see \Statamic\SeoPro\Reporting\File\ReportRepository
 * @see \Statamic\SeoPro\Reporting\Eloquent\ReportRepository
 * @link \Statamic\SeoPro\Reporting\Report
 */
class Report extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ReportRepository::class;
    }
}
