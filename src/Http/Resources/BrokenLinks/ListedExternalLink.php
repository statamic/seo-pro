<?php

namespace Statamic\SeoPro\Http\Resources\BrokenLinks;

use Illuminate\Http\Resources\Json\JsonResource;
use Statamic\SeoPro\BrokenLinks\Reference;

class ListedExternalLink extends JsonResource
{
    public function toArray($request): array
    {
        $link = $this->resource;

        return [
            'id' => $link->id(),
            'url' => $link->url(),
            'broken_since' => $link->brokenSince(),
            'response' => $link->response(),
            'checked_at' => $link->checkedAt(),
            'references' => $link->references()
                ->map(function (Reference $reference): ?array {
                    $type = $reference->type();

                    if (! $type || ! $item = $type->find($reference)) {
                        return null;
                    }

                    if (! $editUrl = $type->editUrl($item)) {
                        return null;
                    }

                    return ['title' => $type->title($item), 'edit_url' => $editUrl];
                })
                ->filter()
                ->values()
                ->all(),
        ];
    }
}
