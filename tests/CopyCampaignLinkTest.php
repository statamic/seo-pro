<?php

namespace Tests;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Term;
use Statamic\Facades\User;

class CopyCampaignLinkTest extends TestCase
{
    #[Test]
    public function it_is_listed_on_the_entry_publish_form_with_the_entry_url()
    {
        $entry = Entry::find('af43e0fb-a338-4433-b60a-3bed773be341');

        $action = $this->getCampaignLinkAction($entry->editUrl());

        $this->assertNotNull($action);
        $this->assertEquals('seo-pro-campaign-link-builder', $action['component']);
        $this->assertFalse($action['runnable']);
        $this->assertEquals('http://cool-runnings.com/magic', $action['url']);
    }

    #[Test]
    public function it_is_listed_on_the_term_publish_form_with_the_term_url()
    {
        $term = Term::find('topics::sneakers');

        $action = $this->getCampaignLinkAction($term->editUrl());

        $this->assertNotNull($action);
        $this->assertEquals('http://cool-runnings.com/topics/sneakers', $action['url']);
    }

    #[Test]
    public function it_is_not_listed_for_entries_without_a_url()
    {
        $collection = tap(Collection::make('plans'))->save();
        $entry = tap(Entry::make()->collection($collection)->slug('basic')->data(['title' => 'Basic']))->save();

        $this->assertNull($this->getCampaignLinkAction($entry->editUrl()));
    }

    #[Test]
    public function it_is_not_listed_when_seo_is_disabled_for_the_section()
    {
        $entry = Entry::find('af43e0fb-a338-4433-b60a-3bed773be341');

        $this->setSeoOnCollection($entry->collection(), false);

        $this->assertNull($this->getCampaignLinkAction($entry->editUrl()));
    }

    #[Test]
    public function it_is_not_listed_in_entry_listings()
    {
        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->postJson(cp_route('collections.entries.actions.bulk', 'articles'), [
                'selections' => ['af43e0fb-a338-4433-b60a-3bed773be341'],
            ])
            ->assertOk()
            ->assertJsonMissing(['handle' => 'copy_campaign_link']);
    }

    private function getCampaignLinkAction(string $editUrl): ?array
    {
        return $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson($editUrl)
            ->assertOk()
            ->collect('itemActions')
            ->firstWhere('handle', 'copy_campaign_link');
    }
}
