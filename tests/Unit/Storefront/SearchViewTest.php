<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Storefront;

use Axitrace\PrestaShop\Storefront\SearchItem;
use Axitrace\PrestaShop\Storefront\SearchView;
use PHPUnit\Framework\TestCase;

final class SearchViewTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, int, int, int|null}>
     */
    public static function totals(): iterable
    {
        yield 'more than one page: the total, not the page size' => [37, 12, 1, 37];
        yield 'second page keeps the total' => [37, 12, 2, 37];
        yield 'one result' => [1, 1, 1, 1];
        yield 'a total read from the database as a string' => ['37', 12, 1, 37];
        yield 'nothing found, no total set by PrestaShop' => [null, 0, 1, 0];
        yield 'nothing found, total 0' => [0, 0, 1, 0];
        yield 'page past the end, no total set' => [null, 0, 99, null];
        yield 'page past the end, total 0' => [0, 0, 99, null];
        yield 'page past the end, total known' => [37, 0, 99, 37];
        yield 'search module without a total' => [null, 12, 1, null];
        yield 'search module total 0 next to products' => [0, 12, 1, null];
        yield 'search module total below the page' => [5, 12, 1, null];
        yield 'not a number' => ['many', 12, 1, null];
        yield 'negative' => [-1, 3, 1, null];
    }

    /** @dataProvider totals */
    public function testTrustedTotal(mixed $reported, int $productCount, int $page, ?int $expected): void
    {
        self::assertSame($expected, SearchView::trustedTotal($reported, $productCount, $page));
    }

    public function testTypedTerm(): void
    {
        self::assertSame(' Red "sofa" ', SearchView::typedTerm(' Red "sofa" '));
        foreach ([false, null, '', "  \t", ['sofa']] as $nothingTyped) {
            self::assertSame('', SearchView::typedTerm($nothingTyped));
        }
    }

    public function testItemsKeepTheDisplayOrder(): void
    {
        $items = SearchItem::listFrom([
            new \ArrayObject(['id_product' => '7', 'name' => 'Poster', 'url' => 'https://shop.example/en/art/7-poster.html']),
            ['id_product' => 1, 'id_product_attribute' => 4, 'name' => 'T-shirt', 'url' => 'https://shop.example/en/men/1-4-t-shirt.html#/2-size-m'],
        ], 100);

        self::assertSame([7, 1], array_column($items, 'productId'));
        self::assertSame('https://shop.example/en/men/1-4-t-shirt.html#/2-size-m', $items[1]->url);
    }

    public function testListIsBounded(): void
    {
        $product = ['id_product' => 1, 'name' => 'x', 'url' => 'https://shop.example/1'];

        self::assertCount(100, SearchItem::listFrom(array_fill(0, 150, $product), 100));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadableLists(): iterable
    {
        $good = ['id_product' => 1, 'name' => 'x', 'url' => 'https://shop.example/1'];
        yield 'no list' => [null];
        yield 'an entry without id' => [[$good, ['name' => 'Banner', 'url' => 'https://shop.example/sale'], $good]];
        yield 'an entry without address' => [[$good, ['id_product' => 2, 'name' => 'y']]];
        yield 'an entry that is no product' => [[$good, 'banner']];
    }

    /** @dataProvider unreadableLists */
    public function testAnUnreadableEntryIsRefusedInsteadOfShiftingThePositions(mixed $products): void
    {
        $this->expectException(\UnexpectedValueException::class);
        SearchItem::listFrom($products, 100);
    }
}
