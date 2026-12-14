<?php

namespace Tests\Reporting\Eloquent;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Entry;
use Statamic\Facades\Term;
use Statamic\SeoPro\Reporting\Chunk;
use Statamic\SeoPro\Reporting\Eloquent\ReportModel;
use Statamic\SeoPro\Reporting\Eloquent\ReportPageModel;
use Statamic\SeoPro\Reporting\Report;
use Tests\Reporting\GeneratesContent;
use Tests\TestCase;

class GenerateReportTest extends TestCase
{
    use GeneratesContent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Entry::all()->each->delete();
        Term::all()->each->delete();

        if ($this->files->exists($path = storage_path('statamic/seopro/reports'))) {
            $this->files->deleteDirectory($path);
        }
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('statamic.seo-pro.reports.driver', 'database');
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../src/Commands/stubs');
    }

    #[Test]
    public function it_stores_a_chunked_report_in_the_database()
    {
        config(['statamic.seo-pro.reports.queue_chunk_size' => 3]);

        $this
            ->generateEntries(5)
            ->generateTerms(5);

        $this->artisan('statamic:seo-pro:generate-report')
            ->assertSuccessful();

        $this->assertDatabaseHas('seo_pro_reports', ['id' => 1, 'status' => 'fail', 'pages_crawled' => 10, 'pages_actionable' => 10]);
        $this->assertDatabaseCount('seo_pro_report_pages', 10);
        $this->assertDatabaseCount('seo_pro_report_chunks', 0);

        $report = Report::find(1);
        $this->assertSame(86.0, $report->score());
        $this->assertSame('fail', $report->status());
        $this->assertTrue($report->isGenerated());
        $this->assertCount(10, $report->withPages()->pages());
        $this->assertSame('fail', $report->pages()->first()->status());
        $this->assertFileDoesNotExist(storage_path('statamic/seopro/reports'));
    }

    #[Test]
    public function retrying_a_completed_chunk_does_not_rewrite_pages_or_finalize_again()
    {
        $this->generateEntries(1);
        $report = Report::create()->save();
        $chunk = new Chunk(1, [Entry::all()->first()->id()], $report);
        $chunk->save();

        $saveCount = 0;
        ReportModel::saving(function () use (&$saveCount) {
            $saveCount++;
        });

        $chunk->queueGenerate();
        $page = ReportPageModel::query()
            ->first();

        $this->travel(1)->minute();
        $chunk->queueGenerate();

        $this->assertSame(1, $saveCount);
        $this->assertTrue($page->updated_at->equalTo($page->fresh()->updated_at));
    }

    #[Test]
    public function retrying_the_last_chunk_can_finish_an_interrupted_report()
    {
        $report = Report::create()->save();
        ReportPageModel::query()
            ->create([
                'report_id' => $report->id(),
                'page_id' => 'entry-1',
                'data' => ['canonical_url' => 'https://example.com', 'site' => 'default'],
            ]);

        (new Chunk(1, ['entry-1'], $report))->queueGenerate();

        $generated = $report->fresh();
        $this->assertTrue($generated->isGenerated());
        $this->assertSame(1, $generated->pagesCrawled());
    }

    #[Test]
    public function it_preserves_the_date_when_generating_an_existing_report()
    {
        $this->generateEntries(1);
        $report = Report::create()->save();

        $this->travel(10)->minutes();

        $this->artisan('statamic:seo-pro:generate-report', ['--report' => $report->id()])
            ->assertSuccessful();

        $generated = $report->fresh();
        $this->assertTrue($generated->isGenerated());
        $this->assertSame($report->date()->timestamp, $generated->date()->timestamp);
    }

    #[Test]
    public function retrying_the_command_leaves_completed_reports_alone()
    {
        $this->generateEntries(1);
        $report = Report::create()->generate();
        $this->generateTerms(1);

        $this->artisan('statamic:seo-pro:generate-report', ['--report' => $report->id()])
            ->assertSuccessful();

        $this->assertDatabaseCount('seo_pro_report_pages', 1);
    }

    #[Test]
    public function it_does_not_recreate_a_deleted_report()
    {
        $report = Report::create()->save();
        $report->delete();

        $this->artisan('statamic:seo-pro:generate-report', ['--report' => $report->id()])
            ->assertSuccessful();

        $this->assertDatabaseCount('seo_pro_reports', 0);
    }
}
