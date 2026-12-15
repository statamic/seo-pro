<?php

namespace Tests\BrokenLinks;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\SeoPro\Facades;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\BrokenLinks\Fixtures\Products;
use Tests\TestCase;

class ScanBrokenLinksCommandTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function it_scans_entries_for_links()
    {
        Blueprint::make('article')
            ->setContents([
                'fields' => [
                    ['handle' => 'title', 'field' => ['type' => 'text']],
                    ['handle' => 'body', 'field' => ['type' => 'textarea']],
                ],
            ])
            ->setNamespace('collections.blog')
            ->save();

        Collection::make('blog')
            ->save();

        $entry = Entry::make()
            ->collection('blog')
            ->blueprint('article')
            ->slug('hello-world')
            ->data(['title' => 'Hello World', 'body' => 'Read more at https://example.com/hello']);

        $entry->save();

        $this->assertCount(0, Facades\ExternalLink::all());

        $this->artisan('statamic:seo-pro:scan-broken-links')
            ->assertSuccessful();

        $link = Facades\ExternalLink::findByUrl('https://example.com/hello', 'default');

        $this->assertEquals("entry::{$entry->id()}::default", $link->references()->sole()->key());
    }

    #[Test]
    public function it_scans_terms_for_links()
    {
        Blueprint::make('tag')
            ->setContents([
                'fields' => [
                    ['handle' => 'title', 'field' => ['type' => 'text']],
                    ['handle' => 'source', 'field' => ['type' => 'text']],
                ],
            ])
            ->setNamespace('taxonomies.tags')
            ->save();

        Taxonomy::make('tags')
            ->save();

        Term::make()
            ->taxonomy('tags')
            ->slug('news')
            ->data(['title' => 'News', 'source' => 'https://example.com/news'])
            ->save();

        $this->assertCount(0, Facades\ExternalLink::all());

        $this->artisan('statamic:seo-pro:scan-broken-links')
            ->assertSuccessful();

        $link = Facades\ExternalLink::findByUrl('https://example.com/news', 'default');

        $this->assertEquals('term::tags::news::default', $link->references()->sole()->key());
    }

    #[Test]
    public function it_scans_global_sets_for_links()
    {
        Blueprint::make('footer')
            ->setContents([
                'fields' => [
                    ['handle' => 'social_url', 'field' => ['type' => 'text']],
                ],
            ])
            ->setNamespace('globals.footer')
            ->save();

        $globalSet = GlobalSet::make('footer')
            ->title('Footer');

        $globalSet->save();

        $globalSet->makeLocalization('default')
            ->data(['social_url' => 'https://example.com/social'])
            ->save();

        $this->assertCount(0, Facades\ExternalLink::all());

        $this->artisan('statamic:seo-pro:scan-broken-links')
            ->assertSuccessful();

        $link = Facades\ExternalLink::findByUrl('https://example.com/social', 'default');

        $this->assertEquals('global::footer::default', $link->references()->sole()->key());
    }

    #[Test]
    public function it_scans_registered_reference_types()
    {
        Products::register();

        Products::$products = [
            ['id' => '123', 'description' => 'Made by https://example.com/maker'],
        ];

        $this->artisan('statamic:seo-pro:scan-broken-links')
            ->assertSuccessful();

        $link = Facades\ExternalLink::findByUrl('https://example.com/maker', 'default');

        $this->assertEquals('product::123::default', $link->references()->sole()->key());
    }
}
