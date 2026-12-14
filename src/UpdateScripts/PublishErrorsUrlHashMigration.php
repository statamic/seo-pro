<?php

namespace Statamic\SeoPro\UpdateScripts;

use Illuminate\Support\Facades\File;
use Statamic\Support\Str;
use Statamic\UpdateScripts\UpdateScript;

class PublishErrorsUrlHashMigration extends UpdateScript
{
    public function shouldUpdate($newVersion, $oldVersion)
    {
        return $this->isUpdatingTo('7.17.0');
    }

    public function update()
    {
        if (! $this->errorsTableMigrationExists()) {
            return;
        }

        $name = 'add_url_hash_to_seo_pro_errors_table.php';
        $filename = date('Y_m_d_His').'_'.$name;

        File::copy(__DIR__.'/stubs/'.$name, database_path('migrations/'.$filename));

        $this->console()->info("Migration [database/migrations/{$filename}] published successfully.");
        $this->console()->comment('Run `php artisan migrate` to apply it.');
    }

    private function errorsTableMigrationExists(): bool
    {
        return collect(File::allFiles(database_path('migrations')))
            ->map->getFilename()
            ->contains(fn (string $filename) => Str::contains($filename, 'create_seo_pro_errors_table.php'));
    }
}
