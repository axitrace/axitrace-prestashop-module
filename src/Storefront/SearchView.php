<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Storefront;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** A product search shown on a results page: what was searched, how many products PrestaShop found, this page's list. */
final class SearchView
{
    /**
     * @param int|null              $total products found over all pages; null = PrestaShop did not say
     * @param list<SearchItem>|null $items products of this page in display order; null = the list could not be read
     */
    public function __construct(
        public readonly string $term,
        public readonly ?int $total,
        public readonly ?array $items,
    ) {
    }

    /**
     * The phrase as the shop used it, or '' when nothing was typed. PrestaShop puts false (no `s` in the
     * address, a tag listing) or an array (`s[]=`) into the query too.
     */
    public static function typedTerm(mixed $searchString): string
    {
        return is_string($searchString) && trim($searchString) !== '' ? $searchString : '';
    }

    /**
     * The total of a PrestaShop search result, or null when it is not known. Never the number of tiles.
     *
     * PrestaShop's own search provider sets no total (null, or 0 in newer versions) when a page has no
     * products. On the first page that means nothing was found; on a later page it is a page past the
     * end of a search that may well have results. A total below the number of products on the page is
     * a search module that did not set it.
     *
     * @param mixed $reported     ProductSearchResult::getTotalProductsCount()
     * @param int   $productCount products the result holds for this page
     */
    public static function trustedTotal(mixed $reported, int $productCount, int $page): ?int
    {
        $total = is_int($reported) || (is_string($reported) && ctype_digit($reported)) ? (int) $reported : 0;
        if ($total > 0) {
            return $total >= $productCount ? $total : null;
        }

        return $productCount === 0 && $page <= 1 ? 0 : null;
    }
}
