<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Normalizer;

use Axitrace\PrestaShop\Normalizer\ConversionValueBasis;
use Axitrace\PrestaShop\Normalizer\OrderEventNormalizer;
use Axitrace\PrestaShop\Normalizer\PlatformInfo;
use Axitrace\PrestaShop\Normalizer\PurchaseCostResolver;
use Axitrace\PrestaShop\Purchase\PurchaseLine;
use Axitrace\PrestaShop\Purchase\PurchaseOrder;
use Axitrace\PrestaShop\Tests\Unit\Support\Fixtures;
use Axitrace\PrestaShop\Tests\Unit\Support\MutableClock;
use Axitrace\PrestaShop\Tests\Unit\Support\SpyLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The order value contract AxiTrace restores the value of an order from
 * (tests/fixtures/order-value-cases.json, a byte-for-byte copy of contracts/order-value-cases.json
 * in the AxiTrace repository; never edit the copy). The server and the browser purchase must carry
 * exactly the amounts of the contract for every PrestaShop case and value basis.
 */
final class OrderValueContractTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string, array<string, mixed>, float}>
     */
    public static function cases(): iterable
    {
        $contract = json_decode((string) file_get_contents(__DIR__ . '/../../fixtures/order-value-cases.json'), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($contract['cases'] as $case) {
            if ($case['source'] !== OrderEventNormalizer::SOURCE) {
                continue;
            }
            foreach ($case['payloads'] as $basis => $payload) {
                yield $case['id'] . ' ' . $basis => [$case['order'], $basis, $payload['explicit']['data'], $contract['tolerance']['explicit']];
            }
        }
    }

    public function testEveryCaseCoversEveryValueBasis(): void
    {
        $bases = [];
        foreach (self::cases() as [, $basis]) {
            $bases[$basis] = ($bases[$basis] ?? 0) + 1;
        }

        self::assertSame(array_column(ConversionValueBasis::cases(), 'value'), array_keys($bases));
        self::assertCount(1, array_unique($bases));
    }

    /**
     * @param array<string, mixed> $facts
     * @param array<string, mixed> $expected
     */
    #[DataProvider('cases')]
    public function testServerAndBrowserPurchaseCarryTheContractValues(array $facts, string $basis, array $expected, float $tolerance): void
    {
        $normalizer = new OrderEventNormalizer(new PlatformInfo('1.3.0', '8.1.7', '8.1.34'), new MutableClock(), new PurchaseCostResolver(), new SpyLogger());
        $order = self::order($facts);
        $valueBasis = ConversionValueBasis::from($basis);

        $server = $normalizer->normalize($order, 'event', 'pk', $valueBasis, null, 'paid', 2);
        self::assertSame('prestashop', $server['source']);
        self::assertContract($expected, $server['data'], $tolerance, 'server');
        self::assertContract($expected, $normalizer->browserPurchase($order, 'event', $valueBasis, null), $tolerance, 'browser');
    }

    /**
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $actual
     */
    private static function assertContract(array $expected, array $actual, float $tolerance, string $path): void
    {
        foreach ($expected as $key => $value) {
            $label = $path . '.' . $key;
            self::assertArrayHasKey($key, $actual, $label);
            if (is_array($value)) {
                self::assertIsArray($actual[$key], $label);
                if (array_is_list($value)) {
                    self::assertCount(count($value), $actual[$key], $label);
                }
                self::assertContract($value, $actual[$key], $tolerance, $label);
            } elseif (is_int($value) || is_float($value)) {
                self::assertIsFloat($actual[$key], $label);
                self::assertEqualsWithDelta($value, $actual[$key], $tolerance, $label);
            } else {
                self::assertSame($value, $actual[$key], $label);
            }
        }
    }

    /**
     * The order as PrestaShop stores it: discounts are inside the paid totals and are no line.
     *
     * @param array<string, mixed> $facts
     */
    private static function order(array $facts): PurchaseOrder
    {
        $lines = [];
        foreach ($facts['lines'] as $i => $line) {
            $lines[] = new PurchaseLine($i + 1, 0, 'SKU-' . $i, 'Product ' . $i, $line['quantity'], (float) $line['unitPriceGross'], (float) $line['unitPriceNet']);
        }

        return new PurchaseOrder(
            1,
            1,
            1,
            1,
            'REFERENCE',
            'ps_wirepayment',
            $facts['currency'],
            (float) $facts['grossTotal'],
            (float) $facts['netTotal'],
            (float) $facts['shippingGross'],
            (float) $facts['shippingNet'],
            '2026-11-03 22:49:33',
            'UTC',
            2,
            true,
            null,
            Fixtures::customer(),
            $lines,
        );
    }
}
