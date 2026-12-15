<?php

namespace Tests;

use Illuminate\Support\Facades\Request;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\SeoPro\Blueprint as SeoBlueprint;
use Statamic\SeoPro\Fields;
use Statamic\SeoPro\Fieldtypes\SeoProFieldtype;

class SeoProFieldtypeTest extends TestCase
{
    #[Test]
    public function it_augments()
    {
        $field = (new SeoProFieldtype)->setField(new Field('test', ['type' => 'seo_pro']));

        $augment = $field->augment([
            'title' => 'Foo',
            'description' => 'Bar',
        ]);

        $this->assertCount(2, $augment);

        $this->assertInstanceOf(Value::class, $augment['title']);
        $this->assertEquals('Foo', $augment['title']->value());

        $this->assertInstanceOf(Value::class, $augment['description']);
        $this->assertEquals('Bar', $augment['description']->value());
    }

    #[Test]
    public function it_augments_for_api_routes()
    {
        config()->set('statamic.editions.pro', true);
        config()->set('statamic.api.enabled', true);
        config()->set('statamic.api.resources.collections', true);

        // Changing our config values above won't register the API routes. To avoid
        // undefined route errors, we'll register what we need here.
        $this->app['router']->get('/api/collection/{collection}/entries/{handle}', fn () => null)->name('statamic.api.collections.entries.show');
        $this->app['router']->getRoutes()->refreshNameLookups();

        $this->app->instance('request', Request::create('/api/collections/pages/entries'));

        $collection = tap(Collection::make('pages'))->save();
        $entry = tap(Entry::make()->collection($collection)->data(['title' => 'Foo', 'description' => 'Bar']))->save();

        $field = (new SeoProFieldtype)->setField((new Field('test', ['type' => 'seo_pro']))->setParent($entry));

        $augment = $field->augment([
            'title' => 'Foo',
            'description' => 'Bar',
        ]);

        $this->assertArrayHasKeys([
            'title',
            'description',
            'site_name',
            'site_name_position',
            'site_name_separator',
            'canonical_url',
            'priority',
            'change_frequency',
            'compiled_title',
            'og_title',
            'prev_url',
            'next_url',
            'home_url',
            'humans_txt',
            'site',
            'alternate_locales',
            'current_hreflang',
            'last_modified',
            'twitter_card',
            'twitter_title',
            'twitter_description',
        ], $augment);

        $this->assertEquals('Foo', (string) $augment['title']);
        $this->assertEquals('Bar', (string) $augment['description']);
        $this->assertEquals('Cool Runnings', (string) $augment['site_name']); // Site default
    }

    #[Test]
    public function it_preloads_fields_grouped_into_sections()
    {
        $field = (new SeoProFieldtype)->setField((new Field('seo', ['type' => 'seo_pro']))->setValue([]));

        $sections = collect($field->preload()['sections']);

        $this->assertEquals(
            [null, 'Meta Data', 'JSON-LD', 'Robots', 'Open Graph', 'X (Twitter)', 'Site Map'],
            $sections->pluck('display')->all()
        );

        $this->assertEquals(['enabled'], collect($sections[0]['fields'])->pluck('handle')->all());
        $this->assertEquals(['sitemap', 'priority', 'change_frequency'], collect($sections[6]['fields'])->pluck('handle')->all());
    }

    #[Test]
    public function it_keeps_fields_before_and_after_seo_in_separate_sections()
    {
        $this->app->instance('request', Request::create('/cp/collections/pages/entries/create'));

        $blueprint = Blueprint::make()->setContents(['tabs' => [
            'SEO Meta' => ['sections' => [
                ['display' => 'Notes', 'fields' => [
                    ['handle' => 'summary', 'field' => ['type' => 'text']],
                    ['handle' => 'notes', 'field' => ['type' => 'text']],
                    ['handle' => 'seo', 'field' => ['type' => 'seo_pro']],
                    ['handle' => 'reviewer', 'field' => ['type' => 'text']],
                ]],
                ['display' => 'Extras', 'fields' => [
                    ['handle' => 'extra', 'field' => ['type' => 'text']],
                ]],
            ]],
        ]]);

        SeoBlueprint::on(new EntryBlueprintFound($blueprint))->addSeoFields();

        $sections = $blueprint->tabs()
            ->get('SEO Meta')
            ->toPublishArray()['sections'];

        $handles = collect($sections)
            ->map(fn ($section) => array_column($section['fields'], 'handle'))
            ->all();

        $this->assertSame([['summary', 'notes'], ['seo'], ['reviewer'], ['extra']], $handles);
        $this->assertSame(['Notes', null, null, 'Extras'], array_map(fn ($section) => $section['display'] ?? null, $sections));
    }

    #[Test]
    public function it_inherits_section_defaults_when_creating_an_entry()
    {
        Collection::make('pages')
            ->cascade(['seo' => ['title' => '{{ custom_title ?? title }}']])
            ->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->get(cp_route('collections.entries.create', ['pages', 'default']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('values.seo.title', ['source' => 'inherit', 'value' => null])
            );
    }

    #[Test]
    public function it_uses_the_ideal_length_range_from_the_config_in_the_title_and_description_fields()
    {
        config()->set('statamic.seo-pro.reports.title_length.warn_min', 20);
        config()->set('statamic.seo-pro.reports.title_length.pass_max', 50);
        config()->set('statamic.seo-pro.reports.meta_description_length.warn_min', 100);
        config()->set('statamic.seo-pro.reports.meta_description_length.pass_max', 150);

        $fields = collect(Fields::new([])->getConfig())->flatMap(fn ($section) => $section['fields'])->keyBy('handle');

        $this->assertEquals('Every URL in your site should have a unique Meta Title, ideally 20–50 characters long.', $fields['title']['field']['instructions']);
        $this->assertEquals('Every URL in your site should have a unique Meta Description, ideally 100–150 characters long.', $fields['description']['field']['instructions']);
        $this->assertEquals(50, $fields['title']['field']['field']['character_limit']);
        $this->assertEquals(150, $fields['description']['field']['field']['character_limit']);
    }
}
