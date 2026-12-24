<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Hook\Front;

use Axitrace\PrestaShop\Hook\Front\SearchContextRenderer;
use Axitrace\PrestaShop\Storefront\SearchItem;
use Axitrace\PrestaShop\Storefront\SearchView;
use PHPUnit\Framework\TestCase;

final class SearchContextRendererTest extends TestCase
{
    public function testTheContractOfTheSearchContext(): void
    {
        $json = (new SearchContextRenderer())->render(new SearchView('red sofa', 37, [
            new SearchItem(12, 'Sofa', 'https://shop.example/en/12-sofa.html'),
        ]));

        self::assertSame(
            ['platform' => 'prestashop', 'term' => 'red sofa', 'total' => 37, 'items' => [
                ['id' => '12', 'name' => 'Sofa', 'url' => 'https://shop.example/en/12-sofa.html'],
            ]],
            json_decode($json, true),
        );
    }

    public function testNothingFoundIsZeroAndAnEmptyList(): void
    {
        self::assertSame(
            '{"platform":"prestashop","term":"zzz","total":0,"items":[]}',
            (new SearchContextRenderer())->render(new SearchView('zzz', 0, [])),
        );
    }

    public function testUnknownTotalAndUnreadableListAreLeftOut(): void
    {
        self::assertSame(['platform' => 'prestashop', 'term' => 'sofa'], (new SearchContextRenderer())->context(new SearchView('sofa', null, null)));
    }

    public function testAtMostAHundredItems(): void
    {
        $items = array_fill(0, 130, new SearchItem(1, 'x', 'https://shop.example/1'));
        $context = (new SearchContextRenderer())->context(new SearchView('x', 130, $items));

        self::assertIsArray($context['items']);
        self::assertCount(SearchContextRenderer::MAX_ITEMS, $context['items']);
        self::assertSame(130, $context['total']);
    }

    public function testAHostilePhraseCannotCloseTheElement(): void
    {
        $term = "</script><script>alert('1')</script> \"mug\" & co";
        $json = (new SearchContextRenderer())->render(new SearchView($term, 0, []));

        foreach (['<', '>', '&', "'"] as $character) {
            self::assertStringNotContainsString($character, $json);
        }
        self::assertSame($term, json_decode($json, true)['term']);
    }

    /** The template carries the element id of the contract with the SDK. */
    public function testTheTemplateElement(): void
    {
        $template = (string) file_get_contents(dirname(__DIR__, 4) . '/views/templates/hook/search_context.tpl');

        self::assertStringContainsString('<script type="application/json" id="' . SearchContextRenderer::ELEMENT_ID . '"', $template);
    }
}
