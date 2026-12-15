<?php

namespace Statamic\SeoPro\Fieldtypes;

use Illuminate\Support\Collection;
use Statamic\Contracts\Entries\Entry;
use Statamic\Contracts\Taxonomies\Term;
use Statamic\Facades\File;
use Statamic\Facades\GraphQL;
use Statamic\Fields\Fields as BlueprintFields;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Section;
use Statamic\SeoPro\Cascade;
use Statamic\SeoPro\Fields as SeoProFields;
use Statamic\SeoPro\GetsSectionDefaults;
use Statamic\SeoPro\SiteDefaults\SiteDefaults;
use Statamic\Statamic;
use Statamic\Support\Arr;

class SeoProFieldtype extends Fieldtype
{
    use GetsSectionDefaults;

    protected $selectable = true;

    public function icon()
    {
        return File::get(__DIR__.'/../../resources/svg/nav-icon.svg');
    }

    public function preProcess($data)
    {
        if ($data === false) {
            $data = ['enabled' => false];
        }

        return $this->fields()->addValues($data ?? [])->preProcess()->values()->all();
    }

    public function preload()
    {
        return [
            'sections' => $this->sections()
                ->map(fn ($section) => new Section(
                    $section,
                    new BlueprintFields($section['fields'], $this->field()->parent())
                ))
                ->map->toPublishArray()
                ->all(),
            'meta' => $this->fields()
                ->addValues($this->field->value())
                ->meta(),
        ];
    }

    private function sections(): Collection
    {
        $parent = $this->field()->parent();

        if (! ($parent instanceof Entry || $parent instanceof Term)) {
            $parent = null;
        }

        return collect(SeoProFields::new($parent)->getConfig());
    }

    public function process($data)
    {
        if (! Arr::get($data, 'enabled')) {
            return false;
        }

        $values = Arr::removeNullValues(
            $this->fields()->addValues($data)->process()->values()->all()
        );

        return Arr::except($values, 'enabled');
    }

    protected function fields()
    {
        $fields = $this->sections()
            ->flatMap(fn ($section) => $section['fields']);

        return new BlueprintFields($fields, $this->field()->parent());
    }

    public function extraRules(): array
    {
        $rules = $this
            ->fields()
            ->addValues((array) $this->field->value())
            ->validator()
            ->rules();

        return collect($rules)->mapWithKeys(function ($rules, $handle) {
            return [$this->field->handle().'.'.$handle => $rules];
        })->all();
    }

    public function augment($data)
    {
        if (empty($data) || ! is_iterable($data)) {
            return $data;
        }

        $augmented = $this->fields()
            ->addValues($data)
            ->augment()
            ->values()
            ->only(array_keys($data))
            ->all();

        if (Statamic::isApiRoute()) {
            $content = $this->field()->parent();

            return (new Cascade)
                ->withSiteDefaults(SiteDefaults::in($content->locale())->augmented())
                ->withSectionDefaults($this->getAugmentedSectionDefaults($content))
                ->with($augmented)
                ->withCurrent($content)
                ->get();
        }

        return $augmented;
    }

    public function toGqlType()
    {
        return GraphQL::type('SeoPro');
    }
}
