<?php

namespace Tests\Reporting\File;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Statamic\SeoPro\Reporting\Chunk;
use Statamic\SeoPro\Reporting\File\ReportRepository;
use Statamic\SeoPro\Reporting\Page;
use Statamic\SeoPro\Reporting\Report;
use Statamic\SeoPro\Reporting\ReportRepository as ReportRepositoryContract;
use Tests\TestCase;

class ReportRepositoryTest extends TestCase
{
    protected $repo;

    protected function getPackageProviders($app): array
    {
        $app['config']->set('cache.serializable_classes', false);

        return parent::getPackageProviders($app);
    }

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->files->exists($path = $this->reportsPath())) {
            $this->files->deleteDirectory($path);
        }

        $this->repo = $this->app->make(ReportRepository::class);
    }

    protected function tearDown(): void
    {
        if ($this->files->exists($path = $this->elsewherePath())) {
            $this->files->deleteDirectory($path);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_binds_the_file_repository_by_default()
    {
        $this->assertInstanceOf(ReportRepository::class, $this->app->make(ReportRepositoryContract::class));
    }

    #[Test]
    public function can_find_report()
    {
        $this->repo->save($this->pendingReport());

        $report = $this->repo->find(1);

        $this->assertInstanceOf(Report::class, $report);
        $this->assertSame(1, $report->id());
        $this->assertSame(1700000000, $report->date()->timestamp);
        $this->assertSame('pending', $report->status());
    }

    #[Test]
    public function the_deprecated_report_methods_respect_the_configured_directory()
    {
        config(['statamic.seo-pro.reports.directory' => $this->elsewherePath()]);

        $report = (new Report)->setId(Report::nextId());
        $this->assertFalse($report->exists());

        $this->savedReport();

        $this->assertTrue($report->exists());
        $this->assertSame($report, $report->load());
        $this->assertSame(1700000000, $report->date()->timestamp);
        $this->assertSame(2, Report::nextId());
        $this->assertSame($this->elsewherePath('1'), $report->parentFolder());
        $this->assertSame($this->elsewherePath('1/report.yaml'), $report->path());
        $this->assertFileExists($report->path());
        $this->assertSame($this->elsewherePath('1/chunks'), $report->chunksFolder());
        $this->assertSame($report->chunksFolder(), Report::preparePath('1/chunks'));
        $this->assertDirectoryExists($report->chunksFolder());
    }

    #[Test]
    public function it_returns_null_for_unknown_ids()
    {
        $this->assertNull($this->repo->find(99));
        $this->assertNull($this->repo->find('abc'));
    }

    #[Test]
    public function can_save_report()
    {
        $this->repo->save($this->pendingReport());

        $this->assertFileExists($this->reportsPath('1/report.yaml'));
    }

    #[Test]
    public function can_delete_report()
    {
        $report = $this->savedReport();

        $this->repo->delete($report);

        $this->assertFileDoesNotExist($this->reportsPath('1'));
    }

    #[Test]
    public function deleting_an_unsaved_report_leaves_existing_reports_alone()
    {
        $this->savedReport();

        $this->repo->delete(Report::create());

        $this->assertFileExists($this->reportsPath('1/report.yaml'));
    }

    #[Test]
    public function it_lists_reports_newest_first()
    {
        $this->repo->save($this->pendingReport());
        $this->repo->save($this->pendingReport());

        $this->assertSame([2, 1], $this->repo->all()->map->id()->all());
    }

    #[Test]
    public function it_finds_the_latest_report()
    {
        $this->assertNull($this->repo->latest());
        $this->assertDirectoryDoesNotExist($this->reportsPath());

        $this->repo->save($this->pendingReport());
        $this->repo->save($this->pendingReport());

        $this->assertSame(2, $this->repo->latest()->id());
    }

    #[Test]
    public function it_assigns_ids_in_save_order()
    {
        $first = $this->pendingReport();
        $second = $this->pendingReport();

        $this->assertNull($first->id());

        $this->repo->save($second);
        $this->repo->save($first);
        $this->repo->save($second);

        $this->assertSame(1, $second->id());
        $this->assertSame(2, $first->id());
    }

    #[Test]
    public function it_reads_the_directory_from_config()
    {
        config(['statamic.seo-pro.reports.directory' => $this->elsewherePath()]);

        $this->repo->save($this->pendingReport());

        $this->assertFileExists($this->elsewherePath('1/report.yaml'));
    }

    #[Test]
    public function it_falls_back_to_the_default_directory_when_the_key_is_missing()
    {
        // A config published before the directory key existed has a reports section without it.
        config(['statamic.seo-pro.reports' => ['keep_recent' => 'all', 'queue_chunk_size' => 1000]]);

        $this->repo->save($this->pendingReport());

        $this->assertFileExists($this->reportsPath('1/report.yaml'));
        $this->assertCount(1, $this->repo->all());
    }

    #[Test]
    public function can_save_chunk()
    {
        $report = $this->savedReport();

        $this->repo->saveChunk(new Chunk(1, ['a', 'b'], $report));

        $this->assertFileExists($this->reportsPath('1/chunks/1/chunk.yaml'));
        $this->assertTrue($this->repo->hasChunks($report));
    }

    #[Test]
    public function can_delete_chunk()
    {
        $report = $this->savedReport();
        $this->repo->saveChunk(new Chunk(1, ['a', 'b'], $report));

        $this->repo->deleteChunk(new Chunk(1, ['a', 'b'], $report));

        $this->assertFalse($this->repo->hasChunks($report));
    }

    #[Test]
    public function can_save_page()
    {
        $report = $this->savedReport();

        $this->repo->savePage((new Page('entry-1', ['canonical_url' => 'http://x/a', 'site' => 'default'], $report))->results(['SiteName' => true]));

        $this->assertCount(1, $this->files->allFiles($this->reportsPath('1/pages')));
    }

    #[Test]
    public function it_loads_pages_for_a_report()
    {
        $report = $this->savedReport();
        $this->repo->savePage((new Page('entry-1', ['canonical_url' => 'http://x/a', 'site' => 'default'], $report))->results(['SiteName' => true]));

        $pages = $this->repo->pages($report);

        $this->assertCount(1, $pages);
        $this->assertSame('entry-1', $pages->first()->id());
        $this->assertSame('http://x/a', $pages->first()->url());
        $this->assertSame(['SiteName' => true], $pages->first()->results());
        $this->assertSame($report, $pages->first()->report());
    }

    #[Test]
    public function pages_can_be_cached_when_serializable_classes_are_restricted()
    {
        $report = $this->savedReport();
        $this->repo->savePage((new Page('entry-1', ['canonical_url' => 'http://x/a', 'site' => 'default'], $report))->results(['SiteName' => true]));

        Cache::store('file')->put('pages', $this->repo->pages($report));

        $pages = Cache::store('file')->get('pages');

        $this->assertInstanceOf(Collection::class, $pages);
        $this->assertSame('entry-1', $pages->first()->id());
    }

    private function reportsPath($append = null)
    {
        return collect([storage_path('statamic/seopro/reports'), $append])->filter()->implode('/');
    }

    private function elsewherePath($append = null)
    {
        return collect([storage_path('statamic/seopro/elsewhere'), $append])->filter()->implode('/');
    }

    private function pendingReport()
    {
        return Report::create()->hydrate([
            'date' => 1700000000,
            'status' => 'pending',
            'score' => null,
            'pages_crawled' => null,
            'pages_actionable' => null,
            'results' => null,
        ]);
    }

    private function savedReport()
    {
        $report = $this->pendingReport();

        $this->repo->save($report);

        return $report;
    }
}
