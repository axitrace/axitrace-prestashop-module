<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Hook\Front;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Storefront\SearchView;

/**
 * The JSON element `axitrace-search-context` of a search results page: the term, the exact total and
 * the products of the page. The AxiTrace SDK reads it and sends the search and the clicks on its
 * results; the element is the same in every AxiTrace shop plugin. It holds nothing about the visitor,
 * so a page cache may serve it to anyone. What is not known is left out, never sent as 0.
 */
final class SearchContextRenderer
{
    public const ELEMENT_ID = 'axitrace-search-context';
    public const PLATFORM = 'prestashop';
    public const MAX_ITEMS = 100;

    /**
     * @return array<string, mixed>
     */
    public function context(SearchView $search): array
    {
        $context = ['platform' => self::PLATFORM, 'term' => $search->term];
        if ($search->total !== null) {
            $context['total'] = $search->total;
        }
        if ($search->items !== null) {
            $context['items'] = [];
            foreach (array_slice($search->items, 0, self::MAX_ITEMS) as $item) {
                // The product id, like `id` of the product.view event: a click and the view join on it.
                $context['items'][] = ['id' => (string) $item->productId, 'name' => $item->name, 'url' => $item->url];
            }
        }

        return $context;
    }

    public function render(SearchView $search): string
    {
        return StorefrontJson::encode($this->context($search));
    }
}
