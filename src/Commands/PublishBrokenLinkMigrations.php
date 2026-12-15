<?php

namespace Statamic\SeoPro\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Statamic\Console\RunsInPlease;
use Statamic\SeoPro\BrokenLinks\Eloquent\ExternalLinkModel;
use Statamic\SeoPro\BrokenLinks\ExternalLink;
use Statamic\SeoPro\BrokenLinks\ExternalLinkRepository;
use Statamic\SeoPro\BrokenLinks\Stache\ExternalLinkRepository as StacheExternalLinkRepository;
use Statamic\SeoPro\Facades\ExternalLink as ExternalLinkFacade;
use Statamic\Statamic;
use Statamic\Support\Str;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\progress;

class PublishBrokenLinkMigrations extends Command
{
    use RunsInPlease;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'statamic:seo-pro:database-broken-links';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Publishes migration for the SEO Pro external links table.';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $this
            ->publishMigration()
            ->runMigration()
            ->importExternalLinks();
    }

    private function publishMigration(): self
    {
        $name = 'create_seo_pro_external_links_table.php';

        $existingMigration = collect(File::allFiles(database_path('migrations')))
            ->map->getFilename()
            ->filter(fn (string $filename): bool => Str::contains($filename, $name))
            ->first();

        if ($existingMigration) {
            $this->components->info("Migration [database/migrations/{$existingMigration}] already exists.");

            return $this;
        }

        $filename = date('Y_m_d_His').'_'.$name;

        $contents = File::get(__DIR__.'/stubs/'.$name);

        File::put(database_path('migrations/'.$filename), $contents);

        $this->components->info("Migration [database/migrations/{$filename}] published successfully.");

        return $this;
    }

    private function runMigration(): self
    {
        Artisan::call('migrate', ['--force' => true], $this->output);

        $this->newLine();

        return $this;
    }

    private function importExternalLinks(): self
    {
        if (! confirm('Would you like to import existing tracked external links?')) {
            return $this;
        }

        Statamic::repository(ExternalLinkRepository::class, StacheExternalLinkRepository::class);

        $query = ExternalLinkFacade::query();

        if (! $linkCount = $query->count()) {
            $this->components->info('There are no external links to import.');

            return $this;
        }

        $progress = progress(label: 'Importing external links', steps: $linkCount);

        $progress->start();

        $query->chunk(50, function (Collection $links) use ($progress): void {
            $links->each(function (ExternalLink $link) use ($progress): void {
                ExternalLinkModel::query()
                    ->updateOrCreate(
                        [
                            'site' => $link->site(),
                            'url_hash' => hash('sha256', $link->url()),
                        ],
                        [
                            'url' => $link->url(),
                            'status_code' => $link->statusCode(),
                            'error' => $link->error(),
                            'broken_since' => $link->brokenSince(),
                            'checked_at' => $link->checkedAt(),
                            'next_check_at' => $link->nextCheckAt(),
                            'notified_at' => $link->notifiedAt(),
                            'references' => $link->referenceKeys(),
                        ]
                    );

                $progress->advance();
            });
        });

        $progress->finish();

        $this->components->info('External links imported successfully.');

        return $this;
    }
}
