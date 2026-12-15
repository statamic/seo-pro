<?php

namespace Tests\BrokenLinks;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\SeoPro\Facades;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class ContentSubscriberTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('statamic.seo-pro.broken_links.enabled', true);
        $app['config']->set('statamic.seo-pro.broken_links.directory', storage_path('statamic/seopro/external-links'));
    }

    #[Test]
    public function it_syncs_links_automatically_when_an_entry_is_saved_and_cleans_up_on_delete()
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
            ->data([
                'title' => 'Hello World',
                'body' => 'Read more at https://example.com/hello',
            ]);

        $entry->save();

        $this->assertCount(1, Facades\ExternalLink::all());
        $this->assertEquals('https://example.com/hello', Facades\ExternalLink::all()->first()->url());
        $this->assertEquals($entry->id(), Facades\ExternalLink::all()->first()->references()->first()->id);

        $entry->delete();

        $this->assertCount(0, Facades\ExternalLink::all());
    }

    #[Test]
    public function it_syncs_links_automatically_when_a_term_is_saved()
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
            ->data([
                'title' => 'News',
                'source' => 'https://example.com/news',
            ])
            ->save();

        $this->assertCount(1, Facades\ExternalLink::all());
        $this->assertEquals('term', Facades\ExternalLink::all()->first()->references()->first()->type);
    }

    #[Test]
    public function it_syncs_links_in_every_term_localization_and_cleans_up_on_delete()
    {
        config()->set('statamic.system.multisite', true);

        Site::setSites([
            'default' => ['url' => 'http://test.com', 'locale' => 'en_US'],
            'fr' => ['url' => 'http://test.fr', 'locale' => 'fr_FR'],
        ]);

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
            ->sites(['default', 'fr'])
            ->save();

        $term = Term::make()
            ->taxonomy('tags')
            ->slug('news')
            ->dataForLocale('default', ['title' => 'News', 'source' => 'https://example.com/news'])
            ->dataForLocale('fr', ['title' => 'Nouvelles', 'source' => 'https://example.fr/nouvelles']);

        $term->save();

        $references = Facades\ExternalLink::all()->flatMap->references();

        $this->assertCount(2, Facades\ExternalLink::all());
        $this->assertEquals(['default', 'fr'], $references->pluck('site')->sort()->values()->all());
        $this->assertEquals(['News', 'Nouvelles'], $references->map->title()->sort()->values()->all());

        $linkIds = Facades\ExternalLink::all()->map->id()->all();

        $term->slug('updates')
            ->save();

        $links = Facades\ExternalLink::all();

        $this->assertEqualsCanonicalizing($linkIds, $links->map->id()->all());
        $this->assertEquals(['tags::updates', 'tags::updates'], $links->flatMap->references()->pluck('id')->all());

        $term->delete();

        $this->assertCount(0, Facades\ExternalLink::all());
    }

    #[Test]
    public function it_syncs_links_automatically_when_a_global_set_is_saved()
    {
        $globalSet = GlobalSet::make('footer')
            ->title('Footer');

        $globalSet->save();

        Blueprint::make('footer')
            ->setContents([
                'fields' => [
                    ['handle' => 'social_url', 'field' => ['type' => 'text']],
                ],
            ])
            ->setNamespace('globals.footer')
            ->save();

        $globalSet->makeLocalization('en')
            ->data(['social_url' => 'https://example.com/social'])
            ->save();

        $this->assertCount(1, Facades\ExternalLink::all());
        $this->assertEquals('global', Facades\ExternalLink::all()->first()->references()->first()->type);
    }
}
