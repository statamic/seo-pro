<?php

namespace Statamic\SeoPro;

use Statamic\Events;
use Statamic\Statamic;

class Blueprint
{
    const DATA_PROPERTY = [
        Events\EntryBlueprintFound::class => 'entry',
        Events\TermBlueprintFound::class => 'term',
    ];

    protected $blueprint;
    protected $data;

    protected static $addingField = false;

    /**
     * Instantiate blueprint found event handler.
     *
     * @param  mixed  $event
     */
    public function __construct($event)
    {
        $this->blueprint = $event->blueprint;
        $this->data = $this->getEventData($event);
    }

    /**
     * Instantiate blueprint found event handler.
     *
     * @param  mixed  $event
     * @return static
     */
    public static function on($event)
    {
        return new static($event);
    }

    /**
     * Ensure SEO section and fields are added to (or removed from) blueprint.
     *
     * @param  bool  $isEnabled
     */
    public function ensureSeoFields($isEnabled = true)
    {
        $isEnabled
            ? $this->addSeoFields()
            : $this->removeSeoFields();
    }

    /**
     * Add SEO section and fields to blueprint.
     */
    public function addSeoFields()
    {
        if (static::$addingField) {
            return;
        }

        static::$addingField = true;

        $this->blueprint->ensureFieldInTab(
            handle: 'seo',
            config: [
                'type' => 'seo_pro',
                'listable' => false,
                'display' => 'SEO',
                'hide_display' => true,
            ],
            tab: 'SEO Meta'
        );

        $this->blueprint->ensureFieldInTab(
            handle: 'seo_previews',
            config: [
                'type' => 'seo_pro_previews',
                'listable' => false,
                'display' => 'SEO Previews',
                'localizable' => false,
                'hide_display' => true,
                'if' => 'custom showSeoProPreviews',
            ],
            tab: 'SEO Previews',
            prepend: true
        );

        if (Statamic::isCpRoute()) {
            $this->splitSectionAroundSeoField();
        }

        static::$addingField = false;
    }

    private function splitSectionAroundSeoField(): void
    {
        $contents = $this->blueprint->contents();

        foreach ($contents['tabs'] as $tab => $config) {
            foreach ($config['sections'] ?? [] as $index => $section) {
                $fields = $section['fields'] ?? [];
                $position = collect($fields)->search(fn ($field) => ($field['handle'] ?? null) === 'seo');

                if ($position === false) {
                    continue;
                }

                if (count($fields) === 1 || data_get($fields[$position], 'field.type') !== 'seo_pro') {
                    return;
                }

                $after = array_slice($fields, $position + 1);
                $before = array_slice($fields, 0, $position);
                $sections = [['fields' => [$fields[$position]]]];

                if ($before) {
                    array_unshift($sections, ['fields' => $before] + $section);
                }

                if ($after) {
                    $sections[] = ['fields' => $after] + ($before ? [] : $section);
                }

                array_splice($contents['tabs'][$tab]['sections'], $index, 1, $sections);
                $this->blueprint->setContents($contents);

                return;
            }
        }
    }

    /**
     * Remove SEO section and fields from blueprint.
     */
    public function removeSeoFields()
    {
        $this->blueprint->removeTab('SEO Meta');
        $this->blueprint->removeTab('SEO Previews');
    }

    /**
     * Get event data.
     *
     * @param  mixed  $event
     * @return mixed
     */
    protected function getEventData($event)
    {
        $eventClass = get_class($event);

        $dataProperty = static::DATA_PROPERTY[$eventClass];

        return $event->{$dataProperty};
    }
}
