<?php

namespace Tests\BrokenLinks\Fixtures;

use Statamic\SeoPro\BrokenLinks\Reference;
use Statamic\SeoPro\BrokenLinks\ReferenceType;

class Products extends ReferenceType
{
    protected static $handle = 'product';

    public static array $products = [];

    public function items(): iterable
    {
        return self::$products;
    }

    public function id($product): string
    {
        return $product['id'];
    }

    public function values($product): array
    {
        return $product;
    }

    public function title(Reference $reference): ?string
    {
        return "Product {$reference->id}";
    }

    public function editUrl(Reference $reference): ?string
    {
        return "/cp/products/{$reference->id}/{$reference->site}";
    }
}
