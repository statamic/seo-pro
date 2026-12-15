<?php

namespace Statamic\SeoPro\Commands;

use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;
use Statamic\SeoPro\BrokenLinks\ReferenceTypes;

class ScanBrokenLinksCommand extends Command
{
    use RunsInPlease;

    protected $signature = 'statamic:seo-pro:scan-broken-links';

    protected $description = "Scan your site's content for broken links.";

    public function handle(ReferenceTypes $types): int
    {
        $itemCount = 0;

        foreach ($types->all() as $type) {
            foreach ($type->items() as $item) {
                $type::scan($item);

                $itemCount++;
            }
        }

        $this->components->info("Scanned {$itemCount} item(s) for external links.");

        return self::SUCCESS;
    }
}
