<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Storefront;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** One product of a search results page, as PrestaShop presents it to the theme. */
final class SearchItem
{
    public function __construct(
        public readonly int $productId,
        public readonly string $name,
        public readonly string $url,
    ) {
    }

    /**
     * The products of a listing in display order, from the presented products (arrays or PrestaShop
     * lazy arrays) the theme renders. One product without id or address makes the list unreadable:
     * leaving it out would move the place of every product after it.
     *
     * @return list<self>
     */
    public static function listFrom(mixed $products, int $max): array
    {
        if (!is_iterable($products)) {
            throw new \UnexpectedValueException('The listing has no product list.');
        }

        $items = [];
        foreach ($products as $product) {
            if (count($items) >= $max) {
                break;
            }
            $readable = is_array($product) || $product instanceof \ArrayAccess;
            $id = $readable ? (int) ($product['id_product'] ?? 0) : 0;
            $url = $readable ? (string) ($product['url'] ?? '') : '';
            if ($id <= 0 || $url === '') {
                throw new \UnexpectedValueException(sprintf('Listing entry %d has no product id or address.', count($items) + 1));
            }
            $items[] = new self($id, (string) ($product['name'] ?? ''), $url);
        }

        return $items;
    }
}
