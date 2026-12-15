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

    public function find(Reference $reference): mixed
    {
        return collect(self::$products)->firstWhere('id', $reference->id)
            ?? ['id' => $reference->id];
    }

    public function id($product): string
    {
        return $product['id'];
    }

    public function values($product): array
    {
        return $product;
    }

    public function title($product): ?string
    {
        return "Product {$product['id']}";
    }

    public function editUrl($product): ?string
    {
        return "/cp/products/{$product['id']}";
    }
}
