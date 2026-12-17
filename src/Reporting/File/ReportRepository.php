<?php

namespace Statamic\SeoPro\Reporting\File;

use Illuminate\Support\Collection;
use Statamic\Facades\File;
use Statamic\Facades\Folder;
use Statamic\Facades\YAML;
use Statamic\SeoPro\Reporting\Chunk;
use Statamic\SeoPro\Reporting\Page;
use Statamic\SeoPro\Reporting\Report;
use Statamic\SeoPro\Reporting\ReportRepository as RepositoryContract;

class ReportRepository implements RepositoryContract
{
    public function all(): Collection
    {
        return $this->reportIds()
            ->map(fn ($id) => $this->find($id))
            ->filter()
            ->sortByDesc
            ->id()
            ->values();
    }

    private function reportIds(): Collection
    {
        if (! File::exists($directory = $this->directory())) {
            return collect();
        }

        return Folder::getFolders($directory)
            ->map(fn ($path) => (int) pathinfo($path)['filename']);
    }

    public function find($id): ?Report
    {
        if (! File::exists($path = $this->reportPath($id))) {
            return null;
        }

        return Report::create($id)->hydrate(YAML::parse(File::get($path)));
    }

    public function latest(): ?Report
    {
        return $this->all()->first();
    }

    public function save(Report $report): void
    {
        if (! $report->id()) {
            $report->id($this->reportIds()->max() + 1);
        }

        File::put($this->reportPath($report->id()), YAML::dump($report->fileData()));
    }

    public function delete(Report $report): void
    {
        if ($report->id()) {
            File::delete($this->reportDirectory($report->id()));
        }
    }

    public function pages(Report $report): Collection
    {
        return Folder::getFilesRecursively($this->reportDirectory($report->id()).'/pages')
            ->toBase()
            ->map(fn ($file) => YAML::parse(File::get($file)))
            ->map(fn ($yaml) => (new Page($yaml['id'], $yaml['data'], $report))->results($yaml['results']));
    }

    public function savePage(Page $page): void
    {
        File::put($this->pagePath($page), YAML::dump($page->fileData()));
    }

    public function saveChunk(Chunk $chunk): void
    {
        File::put($this->chunkDirectory($chunk).'/chunk.yaml', YAML::dump($chunk->fileData()));
    }

    public function hasChunk(Chunk $chunk): bool
    {
        return File::exists($this->chunkDirectory($chunk).'/chunk.yaml');
    }

    public function deleteChunk(Chunk $chunk): void
    {
        File::delete($this->chunkDirectory($chunk));
    }

    public function hasChunks(Report $report): bool
    {
        return File::exists($dir = $this->chunksDirectory($report->id()))
            && Folder::getFolders($dir)->isNotEmpty();
    }

    public function deleteChunks(Report $report): void
    {
        File::delete($this->chunksDirectory($report->id()));
    }

    public static function bindings(): array
    {
        return [];
    }

    public function directory(): string
    {
        return config('statamic.seo-pro.reports.directory', storage_path('statamic/seopro/reports'));
    }

    public function reportDirectory($id): string
    {
        return $this->directory().'/'.$id;
    }

    public function reportPath($id): string
    {
        return $this->reportDirectory($id).'/report.yaml';
    }

    public function chunksDirectory($id): string
    {
        return $this->reportDirectory($id).'/chunks';
    }

    private function chunkDirectory(Chunk $chunk): string
    {
        return $this->chunksDirectory($chunk->report()->id()).'/'.$chunk->id();
    }

    private function pagePath(Page $page): string
    {
        $key = md5($page->id());
        $parts = array_slice(str_split($key, 2), 0, 2);

        return $this->reportDirectory($page->report()->id()).vsprintf('/pages/%s/%s.yaml', [
            implode('/', $parts), $key,
        ]);
    }
}
