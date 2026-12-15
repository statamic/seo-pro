<?php

namespace Tests\BrokenLinks\Eloquent;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\Facades;
use Tests\TestCase;

class PublishBrokenLinkMigrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files->deleteDirectory(storage_path('statamic/seopro/external-links'));

        $this->deletePublishedMigrations();
    }

    protected function tearDown(): void
    {
        $this->deletePublishedMigrations();

        parent::tearDown();
    }

    #[Test]
    public function it_publishes_the_migration_and_imports_file_links()
    {
        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->statusCode(404)
            ->brokenSince(now())
            ->references([
                new Reference(type: 'entry', id: '1', site: 'default'),
            ])
            ->save();

        $this
            ->artisan('statamic:seo-pro:database-broken-links')
            ->expectsConfirmation('Would you like to import existing tracked external links?', 'yes')
            ->assertSuccessful();

        $this->assertCount(1, $this->publishedMigrations());
        $this->assertDatabaseHas('seo_pro_external_links', [
            'url' => 'https://example.com/broken',
            'status_code' => 404,
        ]);
    }

    #[Test]
    public function it_imports_nothing_when_there_are_no_file_links()
    {
        $this
            ->artisan('statamic:seo-pro:database-broken-links')
            ->expectsConfirmation('Would you like to import existing tracked external links?', 'yes')
            ->expectsOutputToContain('no external links to import')
            ->assertSuccessful();

        $this->assertDatabaseCount('seo_pro_external_links', 0);
    }

    private function publishedMigrations()
    {
        return collect($this->files->allFiles(database_path('migrations')))
            ->filter(fn ($file) => str_contains($file->getFilename(), 'create_seo_pro_external_links_table'))
            ->values();
    }

    private function deletePublishedMigrations()
    {
        $this->publishedMigrations()->each(fn ($file) => $this->files->delete($file->getPathname()));
    }
}
