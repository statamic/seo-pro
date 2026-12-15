<?php

namespace Tests\BrokenLinks;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Role;
use Statamic\Facades\Scope;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Facades\User;
use Statamic\SeoPro\BrokenLinks\CheckExternalLinks;
use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\Facades;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\BrokenLinks\Fixtures\Products;
use Tests\TestCase;

class ViewBrokenLinksTest extends TestCase
{
    use FakesHostResolution;
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function can_view_broken_links_index()
    {
        $user = User::make()
            ->makeSuper()
            ->save();

        $this
            ->actingAs($user)
            ->get(cp_route('seo-pro.broken-links.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('seo-pro::BrokenLinks/Index'));
    }

    #[Test]
    public function cant_view_broken_links_without_permission()
    {
        Role::make('test')
            ->addPermission('access cp')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $this
            ->actingAs($user)
            ->get(cp_route('seo-pro.broken-links.index'))
            ->assertRedirect('/cp');
    }

    #[Test]
    public function only_broken_links_are_listed()
    {
        Facades\ExternalLink::make()
            ->id('broken')
            ->url('https://example.com/broken')
            ->checkedAt(now())
            ->brokenSince(now())
            ->save();

        Facades\ExternalLink::make()
            ->id('fine')
            ->url('https://example.com/fine')
            ->checkedAt(now())
            ->save();

        Facades\ExternalLink::make()
            ->id('unchecked')
            ->url('https://example.com/unchecked')
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals(['broken'], array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function the_listing_counts_links_that_have_not_been_checked_yet()
    {
        Facades\ExternalLink::make()
            ->id('broken')
            ->url('https://example.com/broken')
            ->checkedAt(now())
            ->brokenSince(now())
            ->save();

        Facades\ExternalLink::make()
            ->id('one')
            ->url('https://example.com/one')
            ->save();

        Facades\ExternalLink::make()
            ->id('two')
            ->url('https://example.com/two')
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals(2, $response->json('meta.uncheckedCount'));
    }

    #[Test]
    public function only_broken_links_in_authorized_sites_are_listed()
    {
        $this->setSites();

        Facades\ExternalLink::make()
            ->id('english')
            ->site('default')
            ->url('https://example.com/english')
            ->brokenSince(now())
            ->save();

        Facades\ExternalLink::make()
            ->id('french')
            ->site('fr')
            ->url('https://example.com/french')
            ->brokenSince(now())
            ->save();

        Role::make('test')
            ->addPermission('access cp')
            ->addPermission('view seo broken links')
            ->addPermission('access fr site')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals(['french'], array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function references_include_titles_and_edit_urls()
    {
        Collection::make('blog')
            ->save();

        Taxonomy::make('tags')
            ->save();

        $entry = Entry::make()
            ->collection('blog')
            ->slug('hello-world')
            ->data(['title' => 'Hello World']);

        $entry->save();

        $term = Term::make()
            ->taxonomy('tags')
            ->slug('news')
            ->data(['title' => 'News']);

        $term->save();

        $globalSet = GlobalSet::make('footer')
            ->title('Footer');

        $globalSet->save();
        $globalSet->makeLocalization('default')->save();

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->brokenSince(now())
            ->references([
                new Reference(type: 'entry', id: $entry->id(), site: 'default'),
                new Reference(type: 'term', id: $term->id(), site: 'default'),
                new Reference(type: 'global', id: 'footer', site: 'default'),
            ])
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals([
            ['title' => 'Hello World', 'edit_url' => $entry->editUrl()],
            ['title' => 'News', 'edit_url' => $term->inDefaultLocale()->editUrl()],
            ['title' => 'Footer', 'edit_url' => $globalSet->in('default')->editUrl()],
        ], $response->json('data.0.references'));
    }

    #[Test]
    public function references_are_only_editable_by_users_who_can_edit_them()
    {
        Collection::make('blog')
            ->save();

        $entry = Entry::make()
            ->collection('blog')
            ->slug('hello-world');

        $entry->save();

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->brokenSince(now())
            ->references([
                new Reference(type: 'entry', id: $entry->id(), site: 'default'),
            ])
            ->save();

        Role::make('test')
            ->addPermission('access cp')
            ->addPermission('view seo broken links')
            ->addPermission('view blog entries')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals([], $response->json('data.0.references'));
    }

    #[Test]
    public function references_to_custom_content_use_its_reference_type()
    {
        Products::register();

        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->brokenSince(now())
            ->references([
                new Reference(type: 'product', id: '123', site: 'default'),
            ])
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals([
            ['title' => 'Product 123', 'edit_url' => '/cp/products/123'],
        ], $response->json('data.0.references'));
    }

    #[Test]
    public function broken_links_are_sorted_with_the_longest_broken_first_by_default()
    {
        Facades\ExternalLink::make()
            ->id('recent')
            ->url('https://example.com/recent')
            ->brokenSince(now()->subDay())
            ->save();

        Facades\ExternalLink::make()
            ->id('oldest')
            ->url('https://example.com/oldest')
            ->brokenSince(now()->subWeek())
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals(['oldest', 'recent'], array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function the_listing_describes_the_response_each_link_returned()
    {
        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->brokenSince(now())
            ->statusCode(404)
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index'))
            ->assertOk();

        $this->assertEquals('404 Not Found', $response->json('data.0.response'));
    }

    #[Test]
    public function broken_links_can_be_searched_by_url()
    {
        Facades\ExternalLink::make()
            ->id('abc')
            ->url('https://example.com/broken')
            ->brokenSince(now())
            ->save();

        Facades\ExternalLink::make()
            ->id('def')
            ->url('https://example.com/fine')
            ->brokenSince(now())
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $response = $this
            ->actingAs($user)
            ->getJson(cp_route('seo-pro.broken-links.index', ['search' => 'broken']))
            ->assertOk();

        $data = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertEquals('abc', $data[0]['id']);
    }

    #[Test]
    public function the_site_filter_is_offered_for_the_broken_links_listing_in_a_multisite()
    {
        $this->setSites();

        $filters = Scope::filters('broken-links');

        $this->assertTrue($filters->contains(fn ($filter) => $filter->handle() === 'seo_pro_site'));
    }

    #[Test]
    public function a_super_user_can_recheck_all_links()
    {
        Queue::fake();

        config()->set('statamic.seo-pro.broken_links.check.batch_size', 2);

        Facades\ExternalLink::make()
            ->id('one')
            ->url('https://example.com/one')
            ->save();

        Facades\ExternalLink::make()
            ->id('two')
            ->url('https://example.com/two')
            ->save();

        Facades\ExternalLink::make()
            ->id('three')
            ->url('https://example.com/three')
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.recheck-all'))
            ->assertOk();

        Queue::assertPushed(CheckExternalLinks::class, 2);
    }

    #[Test]
    #[DataProvider('recheckMessageProvider')]
    public function rechecking_all_links_sets_expectations_based_on_the_queue_connection(string $connection, string $message)
    {
        config()->set('queue.default', $connection);

        Queue::fake();

        $user = User::make()
            ->makeSuper()
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.recheck-all'))
            ->assertOk()
            ->assertJson(['message' => __($message)]);
    }

    public static function recheckMessageProvider(): array
    {
        return [
            'sync' => ['sync', 'seo-pro::messages.broken_links_rechecked'],
            'queued' => ['redis', 'seo-pro::messages.broken_links_queued_for_rechecking'],
        ];
    }

    #[Test]
    public function a_user_who_can_view_broken_links_can_recheck_all_links()
    {
        Role::make('test')
            ->addPermission('access cp')
            ->addPermission('view seo broken links')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.recheck-all'))
            ->assertOk();
    }

    #[Test]
    public function only_links_in_authorized_sites_are_rechecked()
    {
        $this->setSites();

        Http::fake(['*' => Http::response()]);

        Facades\ExternalLink::make()
            ->id('english')
            ->site('default')
            ->url('https://example.com/english')
            ->save();

        Facades\ExternalLink::make()
            ->id('french')
            ->site('fr')
            ->url('https://example.com/french')
            ->save();

        Role::make('test')
            ->addPermission('access cp')
            ->addPermission('view seo broken links')
            ->addPermission('access fr site')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.recheck-all'))
            ->assertOk();

        $this->assertNull(Facades\ExternalLink::find('english')->checkedAt());
        $this->assertNotNull(Facades\ExternalLink::find('french')->checkedAt());
    }

    #[Test]
    #[DataProvider('selectedLinkMessageProvider')]
    public function rechecking_selected_links_reports_whether_the_check_is_complete(string $connection, array $ids, string $message)
    {
        config()->set('queue.default', $connection);

        Queue::fake();

        foreach ($ids as $id) {
            Facades\ExternalLink::make()
                ->id($id)
                ->url("https://example.com/{$id}")
                ->save();
        }

        $user = User::make()
            ->makeSuper()
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.actions.run'), [
                'action' => 'recheck_link',
                'selections' => $ids,
                'values' => [],
            ])
            ->assertOk()
            ->assertJson(['message' => $message]);
    }

    public static function selectedLinkMessageProvider(): array
    {
        return [
            'sync' => ['sync', ['one'], 'Link rechecked'],
            'queued' => ['redis', ['one', 'two'], 'Links queued for rechecking'],
        ];
    }

    #[Test]
    public function rechecking_a_link_that_has_since_been_deleted_does_not_fail()
    {
        Queue::fake();

        Facades\ExternalLink::make()
            ->id('one')
            ->url('https://example.com/one')
            ->save();

        $user = User::make()
            ->makeSuper()
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.actions.run'), [
                'action' => 'recheck_link',
                'selections' => ['one', 'deleted'],
                'values' => [],
            ])
            ->assertOk();

        Queue::assertPushed(CheckExternalLinks::class, 1);
    }

    #[Test]
    public function a_link_cannot_be_rechecked_by_a_user_without_access_to_its_site()
    {
        $this->setSites();

        Queue::fake();

        Facades\ExternalLink::make()
            ->id('english')
            ->site('default')
            ->url('https://example.com/english')
            ->save();

        Role::make('test')
            ->addPermission('access cp')
            ->addPermission('view seo broken links')
            ->addPermission('access fr site')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.actions.run'), [
                'action' => 'recheck_link',
                'selections' => ['english'],
                'values' => [],
            ])
            ->assertForbidden();

        Queue::assertNotPushed(CheckExternalLinks::class);
    }

    #[Test]
    public function a_user_who_cannot_view_broken_links_cannot_recheck_all_links()
    {
        Role::make('test')
            ->addPermission('access cp')
            ->save();

        $user = User::make()
            ->assignRole('test')
            ->save();

        $this
            ->actingAs($user)
            ->postJson(cp_route('seo-pro.broken-links.recheck-all'))
            ->assertForbidden();
    }

    private function setSites(): void
    {
        config()->set('statamic.editions.pro', true);
        config()->set('statamic.system.multisite', true);

        Site::setSites([
            'default' => ['url' => 'http://test.com', 'locale' => 'en_US'],
            'fr' => ['url' => 'http://test.fr', 'locale' => 'fr_FR'],
        ]);
    }
}
