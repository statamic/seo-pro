<?php

namespace Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\Cache;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Console\Composer\Lock;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Config;
use Statamic\Facades\Entry;
use Statamic\Facades\URL;
use Statamic\SeoPro\Sitemap\Page;
use Statamic\SeoPro\Sitemap\Sitemap;

class SitemapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if ($this->files->exists($folder = resource_path('views/vendor/seo-pro'))) {
            $this->files->deleteDirectory($folder);
        }

        $this->files->makeDirectory($folder, 0755, true);
    }

    protected function tearDown(): void
    {
        URL::enforceTrailingSlashes(false);
        URL::clearUrlCache();

        parent::tearDown();
    }

    public static function trailingSlashProvider()
    {
        return [
            'without trailing slashes (default)' => [
                fn () => null,
                fn ($expected) => $expected,
            ],
            'with trailing slashes' => [
                fn () => URL::enforceTrailingSlashes(true),
                function ($expected) {
                    if (is_array($expected)) {
                        return array_map(fn ($line) => str_replace('</loc>', '/</loc>', $line), $expected);
                    }

                    return str_replace('</loc>', '/</loc>', $expected);
                },
            ],
        ];
    }

    #[Test]
    #[DataProvider('trailingSlashProvider')]
    public function it_outputs_sitemap_xml($setupTrailingSlashes, $processExpected)
    {
        $setupTrailingSlashes();

        $today = now()->format('Y-m-d');

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder($processExpected([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
                '<url>',
                '<loc>http://cool-runnings.com</loc>',
                '<lastmod>2020-11-24</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/about</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/articles</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/dance</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/magic</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/nectar</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/topics</loc>',
                '<lastmod>2020-01-20</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '</urlset>',
            ]), escape: false)
            ->getContent();

        $this->assertCount(7, $this->getPagesFromSitemapXml($content));
    }

    #[Test]
    public function it_404s_when_sitemap_xml_is_disabled()
    {
        Config::set('statamic.seo-pro.sitemap.enabled', false);

        $this->get('/sitemap.xml')->assertStatus(404);
    }

    #[Test]
    #[DataProvider('trailingSlashProvider')]
    #[DefineEnvironment('setCustomSitemapXmlUrl')]
    public function it_outputs_sitemap_xml_with_custom_url($setupTrailingSlashes, $processExpected)
    {
        $setupTrailingSlashes();

        $this->get('/sitemap.xml')->assertStatus(404);

        $content = $this
            ->get('/gps.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->getContent();

        $expected = $processExpected('<loc>http://cool-runnings.com</loc>');

        $this->assertStringContainsStringIgnoringLineEndings($expected, $content);
    }

    #[Test]
    public function it_outputs_sitemap_xml_with_custom_view()
    {
        $this->files->put(resource_path('views/vendor/seo-pro/sitemap.antlers.html'), '{{ xml_header }} test');

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->getContent();

        $this->assertEquals('<?xml version="1.0" encoding="UTF-8"?> test', $content);
    }

    /**
     * @see https://github.com/statamic/seo-pro/issues/704
     */
    #[Test]
    public function it_doesnt_reference_an_xsl_stylesheet()
    {
        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 5);

        $this->get('/sitemap.xml')->assertOk()->assertDontSee('xml-stylesheet', false);
        $this->get('/sitemap_1.xml')->assertOk()->assertDontSee('xml-stylesheet', false);
    }

    #[Test]
    public function it_uses_cascade_to_generate_priorities()
    {
        $this
            ->setSeoInSiteDefaults([
                'priority' => 0.1,
            ])
            ->setSeoOnCollection(Collection::find('pages'), [
                'priority' => 0.2,
            ])
            ->setSeoOnEntry(Entry::findByUri('/about')->entry(), [
                'priority' => 0.3,
            ]);

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->getContent();

        $priorities = $this->getPagesFromSitemapXml($content)->pluck('priority', 'loc');

        $this->assertEquals('0.3', $priorities->get('http://cool-runnings.com/about'));
        $this->assertEquals('0.2', $priorities->get('http://cool-runnings.com/articles'));
        $this->assertEquals('0.1', $priorities->get('http://cool-runnings.com/dance'));
    }

    #[Test]
    public function it_uses_cascade_to_generate_frequencies()
    {
        $this
            ->setSeoInSiteDefaults([
                'change_frequency' => 'weekly',
            ])
            ->setSeoOnCollection(Collection::find('pages'), [
                'change_frequency' => 'daily',
            ])
            ->setSeoOnEntry(Entry::findByUri('/about')->entry(), [
                'change_frequency' => 'hourly',
            ]);

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->getContent();

        $frequencies = $this->getPagesFromSitemapXml($content)->pluck('changefreq', 'loc');

        $this->assertEquals('hourly', $frequencies->get('http://cool-runnings.com/about'));
        $this->assertEquals('daily', $frequencies->get('http://cool-runnings.com/articles'));
        $this->assertEquals('weekly', $frequencies->get('http://cool-runnings.com/dance'));
    }

    #[Test]
    public function it_excludes_entries_with_sitemap_disabled()
    {
        $this->setSeoOnEntry(Entry::findByUri('/about')->entry(), [
            'sitemap' => false,
        ]);

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->getContent();

        $locs = $this->getPagesFromSitemapXml($content)->pluck('loc');

        $this->assertCount(6, $locs);
        $this->assertNotContains('http://cool-runnings.com/about', $locs);
    }

    /**
     * @see https://github.com/statamic/seo-pro/issues/692
     */
    #[Test]
    public function it_excludes_entries_with_sitemap_disabled_in_section_defaults()
    {
        $this
            ->setSeoOnCollection(Collection::find('pages'), [
                'sitemap' => false,
            ])
            ->setSeoOnEntry(Entry::findByUri('/about')->entry(), [
                'title' => 'Custom Title',
            ]);

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->getContent();

        $locs = $this->getPagesFromSitemapXml($content)->pluck('loc');

        $this->assertNotContains('http://cool-runnings.com/about', $locs);
        $this->assertNotContains('http://cool-runnings.com/articles', $locs);
    }

    #[Test]
    public function it_doesnt_generate_pages_for_content_without_uris()
    {
        $this->files->put(base_path('content/collections/articles.yaml'), 'route: null');

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->getContent();

        $this->assertCount(4, $this->getPagesFromSitemapXml($content));
    }

    protected function setCustomSitemapXmlUrl($app)
    {
        $app->config->set('statamic.seo-pro.sitemap', [
            'enabled' => true,
            'url' => 'gps.xml',
            'expire' => 60,
        ]);
    }

    protected function getPagesFromSitemapXml($content)
    {
        $data = json_decode(json_encode(simplexml_load_string($content)), true);

        return collect($data['url']);
    }

    #[Test]
    #[DataProvider('trailingSlashProvider')]
    public function it_outputs_paginated_sitemap_index_xml($setupTrailingSlashes, $processExpected)
    {
        $setupTrailingSlashes();

        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 5);

        $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
                '<sitemap>',
                '<loc>http://cool-runnings.com/sitemap_1.xml</loc>',
                '</sitemap>',
                '<sitemap>',
                '<loc>http://cool-runnings.com/sitemap_2.xml</loc>',
                '</sitemap>',
                '</sitemapindex>',
            ]);
    }

    #[Test]
    #[DataProvider('trailingSlashProvider')]
    public function it_outputs_paginated_sitemap_page_xml($setupTrailingSlashes, $processExpected)
    {
        $setupTrailingSlashes();

        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 5);

        $today = now()->format('Y-m-d');

        $content = $this
            ->get('/sitemap_1.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder($processExpected([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
                '<url>',
                '<loc>http://cool-runnings.com</loc>',
                '<lastmod>2020-11-24</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/about</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/articles</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/dance</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/magic</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
            ]), escape: false)
            ->getContent();

        $this->assertCount(5, $this->getPagesFromSitemapXml($content));

        $content = $this
            ->get('/sitemap_2.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder($processExpected([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
                '<url>',
                '<loc>http://cool-runnings.com/nectar</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/topics</loc>',
                '<lastmod>2020-01-20</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '</urlset>',
            ]), escape: false)
            ->getContent();

        $this->assertCount(2, $this->getPagesFromSitemapXml($content));
    }

    #[Test]
    public function it_404s_on_invalid_pagination_urls()
    {
        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 5);

        $this->get('/sitemap_3.xml')->assertNotFound();
        $this->get('/sitemap_3a.xml')->assertNotFound();
        $this->get('/sitemap_a.xml')->assertNotFound();
    }

    #[Test]
    #[DataProvider('trailingSlashProvider')]
    public function it_can_use_custom_sitemap_queries($setupTrailingSlashes, $processExpected)
    {
        $setupTrailingSlashes();

        // Hacky/temporary version compare, because `reorder()` method we're using
        // in CustomSitemap class below requires 5.29.0+, and we don't want to
        // increase minimum required Statamic version just for test setup
        if (version_compare(ltrim(Lock::file(__DIR__.'/../composer.lock')->getInstalledVersion('statamic/cms'), 'v'), '5.29.0', '<')) {
            $this->markTestSkipped();
        }

        app()->bind(Sitemap::class, CustomSitemap::class);

        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 5);

        $today = now()->format('Y-m-d');

        $this->assertNull(Blink::get('ran-custom-entries-query'));
        $this->assertNull(Blink::get('ran-custom-entries-for-page-query'));

        $content = $this
            ->get('/sitemap_1.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder($processExpected([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
                '<url>',
                '<loc>http://cool-runnings.com/articles</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/dance</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/magic</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/nectar</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/topics</loc>',
                '<lastmod>2020-01-20</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '</urlset>',
            ]), escape: false)
            ->getContent();

        $this->assertEquals(2, Blink::get('ran-custom-entries-query'));
        $this->assertEquals(1, Blink::get('ran-custom-entries-for-page-query'));
        $this->assertCount(5, $this->getPagesFromSitemapXml($content));

        $content = $this
            ->get('/sitemap_2.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder($processExpected([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
                '<url>',
                '<loc>http://cool-runnings.com</loc>',
                '<lastmod>2020-11-24</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/about</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '</urlset>',
            ]), escape: false)
            ->getContent();

        $this->assertEquals(4, Blink::get('ran-custom-entries-query'));
        $this->assertEquals(2, Blink::get('ran-custom-entries-for-page-query'));
        $this->assertCount(2, $this->getPagesFromSitemapXml($content));
    }

    #[Test]
    public function it_outputs_additional_items()
    {
        Sitemap::hook('additional', function ($payload, $next) {
            $payload->items->push((new Page)->with([
                'canonical_url' => url('additional-item'),
                'last_modified' => Carbon::parse('2025-01-01'),
                'change_frequency' => 'monthly',
                'priority' => 0.5,
            ]));

            return $next($payload);
        });

        $today = now()->format('Y-m-d');

        $content = $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
                '<url>',
                '<loc>http://cool-runnings.com</loc>',
                '<lastmod>2020-11-24</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/about</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/articles</loc>',
                '<lastmod>2020-01-17</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/dance</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/magic</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/nectar</loc>',
                '<lastmod>'.$today.'</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/topics</loc>',
                '<lastmod>2020-01-20</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '<url>',
                '<loc>http://cool-runnings.com/additional-item</loc>',
                '<lastmod>2025-01-01</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '</urlset>',
            ], escape: false)
            ->getContent();

        $this->assertCount(8, $this->getPagesFromSitemapXml($content));
    }

    #[Test]
    public function it_sanitizes_special_characters()
    {
        Sitemap::hook('additional', function ($payload, $next) {
            $payload->items->push((new Page)->with([
                'canonical_url' => url('\'"<>&'),
                'last_modified' => Carbon::parse('2025-01-01'),
                'change_frequency' => 'monthly',
                'priority' => 0.5,
            ]));

            return $next($payload);
        });

        $this
            ->get('/sitemap.xml')
            ->assertOk()
            ->assertContentType('text/xml; charset=utf-8')
            ->assertSeeInOrder([
                '<url>',
                '<loc>http://cool-runnings.com/&apos;&quot;&lt;&gt;&amp;</loc>',
                '<lastmod>2025-01-01</lastmod>',
                '<changefreq>monthly</changefreq>',
                '<priority>0.5</priority>',
                '</url>',
                '</urlset>',
            ], escape: false);
    }

    /**
     * @see https://github.com/statamic/seo-pro/issues/727
     */
    #[Test]
    public function it_paginates_all_entries_when_the_last_entry_starts_a_new_page()
    {
        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 6);

        $index = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertSame([
            'http://cool-runnings.com/sitemap_1.xml',
            'http://cool-runnings.com/sitemap_2.xml',
        ], $this->sitemapLocations($index, 'sitemap'));

        $pageOne = $this->get('/sitemap_1.xml')->assertOk()->getContent();
        $pageTwo = $this->get('/sitemap_2.xml')->assertOk()->getContent();

        $this->assertCount(6, $this->sitemapLocations($pageOne));
        $this->assertSame(['http://cool-runnings.com/topics'], $this->sitemapLocations($pageTwo));

        $this->get('/sitemap_3.xml')->assertNotFound();
    }

    /**
     * @see https://github.com/statamic/seo-pro/issues/727
     */
    #[Test]
    public function it_paginates_terms_when_entries_fill_a_complete_page()
    {
        $entries = $this->sitemapPages('entry', 7);
        $terms = $this->sitemapPages('term', 1);

        app()->bind(Sitemap::class, fn () => new PaginatedSitemapFake($entries, $terms));

        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 7);

        $index = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertSame([
            'http://cool-runnings.com/sitemap_1.xml',
            'http://cool-runnings.com/sitemap_2.xml',
        ], $this->sitemapLocations($index, 'sitemap'));

        $pageOneLocations = $this->sitemapLocations($this->get('/sitemap_1.xml')->assertOk()->getContent());
        $pageTwoLocations = $this->sitemapLocations($this->get('/sitemap_2.xml')->assertOk()->getContent());

        $this->assertSame([
            'http://cool-runnings.com/entry-1',
            'http://cool-runnings.com/entry-2',
            'http://cool-runnings.com/entry-3',
            'http://cool-runnings.com/entry-4',
            'http://cool-runnings.com/entry-5',
            'http://cool-runnings.com/entry-6',
            'http://cool-runnings.com/entry-7',
        ], $pageOneLocations);
        $this->assertSame(['http://cool-runnings.com/term-1'], $pageTwoLocations);

        $this->get('/sitemap_3.xml')->assertNotFound();
    }

    /**
     * @see https://github.com/statamic/seo-pro/issues/727
     */
    #[Test]
    public function it_counts_additional_items_in_paginated_sitemaps()
    {
        Sitemap::hook('additional', function ($payload, $next) {
            $payload->items->push((new Page)->with([
                'canonical_url' => url('additional-item'),
                'last_modified' => Carbon::parse('2025-01-01'),
                'change_frequency' => 'monthly',
                'priority' => 0.5,
            ]));

            return $next($payload);
        });

        config()->set('statamic.seo-pro.sitemap.pagination.enabled', true);
        config()->set('statamic.seo-pro.sitemap.pagination.limit', 7);

        $index = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertSame([
            'http://cool-runnings.com/sitemap_1.xml',
            'http://cool-runnings.com/sitemap_2.xml',
        ], $this->sitemapLocations($index, 'sitemap'));

        $this->assertCount(7, $this->sitemapLocations($this->get('/sitemap_1.xml')->assertOk()->getContent()));
        $this->assertSame(
            ['http://cool-runnings.com/additional-item'],
            $this->sitemapLocations($this->get('/sitemap_2.xml')->assertOk()->getContent())
        );

        $this->get('/sitemap_3.xml')->assertNotFound();
    }

    /**
     * @see https://github.com/statamic/seo-pro/issues/727
     */
    #[Test]
    #[DataProvider('paginationBoundaryProvider')]
    public function it_paginates_every_item_once_at_boundaries($entryCount, $termCount, $collectionTermCount, $additionalCount, $expectedPageSizes)
    {
        $entries = $this->sitemapPages('entry', $entryCount);
        $terms = $this->sitemapPages('term', $termCount);
        $collectionTerms = $this->sitemapPages('collection-term', $collectionTermCount);
        $additional = $this->sitemapPages('additional', $additionalCount);

        config()->set('statamic.seo-pro.sitemap.pagination.limit', 100);

        $sitemap = new PaginatedSitemapFake($entries, $terms, $collectionTerms, $additional);
        $expectedUrls = array_map(
            fn (Page $page) => $page->loc(),
            array_merge($entries, $terms, $collectionTerms, $additional)
        );

        $this->assertCount(count($expectedPageSizes), $sitemap->paginatedSitemaps());

        $actualUrls = [];
        foreach ($expectedPageSizes as $index => $expectedSize) {
            $pages = $sitemap->paginatedPages($index + 1);

            $this->assertCount($expectedSize, $pages, 'Page '.($index + 1));
            $actualUrls = array_merge($actualUrls, array_column($pages, 'loc'));
        }

        $this->assertSame($expectedUrls, $actualUrls);
    }

    public static function paginationBoundaryProvider()
    {
        return [
            'single entry' => [1, 0, 0, 0, [1]],
            'exact full page' => [100, 0, 0, 0, [100]],
            'one entry over full page' => [101, 0, 0, 0, [100, 1]],
            'full pages plus term' => [200, 1, 0, 0, [100, 100, 1]],
            'entries and terms share page' => [99, 3, 0, 0, [100, 2]],
            'terms span pages' => [101, 101, 0, 0, [100, 100, 2]],
            'only terms' => [0, 201, 0, 0, [100, 100, 1]],
            'additional item after full page' => [100, 0, 0, 1, [100, 1]],
            'entries and collection terms share page' => [99, 2, 1, 0, [100, 2]],
        ];
    }

    protected function sitemapLocations(string $content, string $element = 'url'): array
    {
        $xml = simplexml_load_string($content);
        $locations = [];

        foreach ($xml->{$element} as $item) {
            $locations[] = (string) $item->loc;
        }

        return $locations;
    }

    protected function sitemapPage(string $url): Page
    {
        return (new Page)->with([
            'canonical_url' => $url,
            'last_modified' => Carbon::parse('2025-01-01'),
            'change_frequency' => 'monthly',
            'priority' => 0.5,
        ]);
    }

    protected function sitemapPages(string $prefix, int $count): array
    {
        if ($count === 0) {
            return [];
        }

        return array_map(
            fn ($i) => $this->sitemapPage(url("{$prefix}-{$i}")),
            range(1, $count)
        );
    }

    #[Test]
    public function it_invalidates_sitemap_cache_when_entry_is_saved()
    {
        $this->get('/sitemap.xml')->assertOk();

        $this->assertNotEmpty(Cache::get(Sitemap::CACHE_KEY.'.keys'));

        Entry::findByUri('/about')->entry()->save();

        $this->assertNull(Cache::get(Sitemap::CACHE_KEY.'.keys'));
    }

    #[Test]
    public function it_invalidates_sitemap_cache_when_entry_is_deleted()
    {
        $this->get('/sitemap.xml')->assertOk();

        $this->assertNotEmpty(Cache::get(Sitemap::CACHE_KEY.'.keys'));

        Entry::findByUri('/about')->entry()->delete();

        $this->assertNull(Cache::get(Sitemap::CACHE_KEY.'.keys'));
    }

    #[Test]
    public function it_invalidates_sitemap_cache_when_collection_is_saved()
    {
        $this->get('/sitemap.xml')->assertOk();

        $this->assertNotEmpty(Cache::get(Sitemap::CACHE_KEY.'.keys'));

        Collection::find('pages')->save();

        $this->assertNull(Cache::get(Sitemap::CACHE_KEY.'.keys'));
    }
}

class PaginatedSitemapFake extends Sitemap
{
    public function __construct(
        public array $entries = [],
        public array $terms = [],
        public array $collectionTerms = [],
        public array $additional = [],
    ) {}

    protected function publishedEntriesCount(): int
    {
        return count($this->entries);
    }

    protected function publishedEntriesForPage(int $page, int $perPage): IlluminateCollection
    {
        return collect(array_slice($this->entries, ($page - 1) * $perPage, $perPage));
    }

    protected function publishedTerms()
    {
        return collect($this->terms);
    }

    protected function publishedCollectionTerms()
    {
        return collect($this->collectionTerms);
    }

    protected function additionalItems(): IlluminateCollection
    {
        return collect($this->additional);
    }
}

class CustomSitemap extends Sitemap
{
    protected function publishedEntriesQuery()
    {
        // count how many times this is called
        Blink::increment('ran-custom-entries-query');

        // reversing from default order, just so we can assert query has effect on output
        return parent::publishedEntriesQuery()->reorder('uri', 'desc');
    }

    protected function publishedEntriesForPage(int $page, int $perPage): IlluminateCollection
    {
        // count how many times this is called
        Blink::increment('ran-custom-entries-for-page-query');

        // also reverse items on individual pages, again so we can assert query has effect on output
        return parent::publishedEntriesForPage($page, $perPage)->reverse();
    }
}
