<?php

namespace Statamic\SeoPro\Commands;

use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\BrokenLinks\ReferenceTypes;
use Statamic\SeoPro\Facades;

class ScanBrokenLinksCommand extends Command
{
    use RunsInPlease;

    protected $signature = 'statamic:seo-pro:scan-broken-links';

    protected $description = "Scan your site's content for broken links.";

    public function handle(ReferenceTypes $types): int
    {
        if (! config('statamic.seo-pro.broken_links.enabled', false)) {
            $this->components->error('Broken link checking is disabled.');

            return self::FAILURE;
        }

        $scanned = [];

        foreach ($types->all() as $type) {
            foreach ($type->items() as $item) {
                $type::scan($item);

                $scanned[$type->reference($item)->key()] = true;
            }
        }

        $this->removeStaleReferences($types, $scanned);

        $itemCount = count($scanned);

        $this->components->info("Scanned {$itemCount} item(s) for external links.");

        return self::SUCCESS;
    }

    private function removeStaleReferences(ReferenceTypes $types, array $scanned): void
    {
        $isStale = fn (Reference $reference): bool => $types->find($reference->type) && ! isset($scanned[$reference->key()]);

        foreach (Facades\ExternalLink::all() as $link) {
            if (! $link->references()->contains($isStale)) {
                continue;
            }

            $remaining = $link->references()->reject($isStale);

            if ($remaining->isEmpty()) {
                $link->delete();

                continue;
            }

            $link->references($remaining)->save();
        }
    }
}
