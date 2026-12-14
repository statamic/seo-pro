<?php

namespace Tests\UpdateScripts;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Statamic\SeoPro\UpdateScripts\PublishErrorsUrlHashMigration;
use Statamic\Testing\Concerns\RunsUpdateScripts;
use Tests\TestCase;

class PublishErrorsUrlHashMigrationTest extends TestCase
{
    use RefreshDatabase, RunsUpdateScripts;

    protected function tearDown(): void
    {
        File::delete(File::glob(database_path('migrations/*seo_pro_errors_table.php')));

        parent::tearDown();
    }

    #[Test]
    public function it_publishes_the_migration_when_errors_are_stored_in_the_database()
    {
        File::put(database_path('migrations/2026_01_01_000000_create_seo_pro_errors_table.php'), '');

        $this->runUpdateScript(PublishErrorsUrlHashMigration::class);

        $this->assertCount(1, File::glob(database_path('migrations/*_add_url_hash_to_seo_pro_errors_table.php')));
    }

    #[Test]
    public function it_does_not_publish_the_migration_when_errors_are_stored_in_the_stache()
    {
        $this->runUpdateScript(PublishErrorsUrlHashMigration::class);

        $this->assertEmpty(File::glob(database_path('migrations/*_add_url_hash_to_seo_pro_errors_table.php')));
    }

    #[Test]
    public function the_migration_hashes_existing_urls()
    {
        Schema::create('seo_pro_errors', function (Blueprint $table) {
            $table->id();
            $table->string('site');
            $table->string('url');
            $table->integer('hits');
            $table->dateTime('last_hit_at')->nullable()->index();
            $table->json('data');
            $table->timestamps();

            $table->index(['site', 'url']);
        });

        DB::table('seo_pro_errors')->insert([
            ['site' => 'default', 'url' => '/foo', 'hits' => 1, 'data' => '[]'],
            ['site' => 'default', 'url' => '/bar', 'hits' => 2, 'data' => '[]'],
        ]);

        (include __DIR__.'/../../src/UpdateScripts/stubs/add_url_hash_to_seo_pro_errors_table.php')->up();

        $this->assertEquals([
            '/foo' => md5('/foo'),
            '/bar' => md5('/bar'),
        ], DB::table('seo_pro_errors')->pluck('url_hash', 'url')->all());
    }
}
