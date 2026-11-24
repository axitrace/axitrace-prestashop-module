<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Relay;

use Axitrace\PrestaShop\Config\ModuleConfig;
use Axitrace\PrestaShop\Domain\StoreDomainClaimTrigger;
use Axitrace\PrestaShop\Relay\RelayEntry;
use Axitrace\PrestaShop\Tests\Unit\Support\EmittedRelayResponse;
use Axitrace\PrestaShop\Tests\Unit\Support\FakeScheduler;
use Axitrace\PrestaShop\Tests\Unit\Support\PurchasePipeline;
use Axitrace\PrestaShop\Tests\Unit\Support\RelayFixture;
use PHPUnit\Framework\TestCase;

/**
 * The actionDispatcherBefore entry: credentials are provisioned once, a relay request is answered
 * and ends the request, every other request is left to PrestaShop.
 */
final class RelayEntryTest extends TestCase
{
    private RelayFixture $shop;

    protected function setUp(): void
    {
        $this->shop = new RelayFixture();
    }

    private function entry(): RelayEntry
    {
        $claimer = (new PurchasePipeline())->domainClaimer();
        $trigger = new StoreDomainClaimTrigger($this->shop->store, $claimer, new FakeScheduler(), $this->shop->clock);

        return new RelayEntry($this->shop->settings, $this->shop->adapter(), $trigger);
    }

    public function testProvisioningGeneratesCredentialsOnceAndMakesTheNextRequestClaim(): void
    {
        $this->shop->store->setGlobal(ModuleConfig::DOMAIN_CLAIM_DUE_AT, '9999999999');

        $this->entry()->provision();

        $credentials = $this->shop->settings->load();
        self::assertNotNull($credentials, 'generated and stored');
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $credentials->key);
        self::assertSame('0', $this->shop->store->get(ModuleConfig::DOMAIN_CLAIM_DUE_AT, 0, 0), 'the next request claims with the relay key');

        $this->shop->store->setGlobal(ModuleConfig::DOMAIN_CLAIM_DUE_AT, '9999999999');
        $this->entry()->provision();
        self::assertEquals($credentials, $this->shop->settings->load(), 'stored credentials are kept');
        self::assertSame('9999999999', $this->shop->store->get(ModuleConfig::DOMAIN_CLAIM_DUE_AT, 0, 0));
    }

    public function testARelayRequestIsAnsweredAndEndsTheRequest(): void
    {
        $credentials = $this->shop->configured();

        try {
            $this->entry()->intercept(
                [$credentials->param => 'k'],
                ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/?' . $credentials->param . '=k', 'REMOTE_ADDR' => '203.0.113.7'],
                ['vt_vid' => 'vid_abcdefgh12'],
                static fn (): string => '',
                '/',
                true,
            );
            self::fail('a relay request must end the request');
        } catch (EmittedRelayResponse $emitted) {
            self::assertSame(204, $emitted->response->status);
            self::assertStringStartsWith('vt_vid=vid_abcdefgh12;', (string) $emitted->response->header('Set-Cookie'));
        }
    }

    public function testAGetOfTheKeepOpIsRefusedSoAPageCacheNeverStoresACookie(): void
    {
        $credentials = $this->shop->configured();

        try {
            $this->entry()->intercept([$credentials->param => 'k'], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?' . $credentials->param . '=k'], ['vt_vid' => 'vid_abcdefgh12'], static fn (): string => '', '/', true);
            self::fail('a relay request must end the request');
        } catch (EmittedRelayResponse $emitted) {
            self::assertSame(405, $emitted->response->status);
            self::assertNull($emitted->response->header('Set-Cookie'));
        }
    }

    public function testOtherRequestsAndShopsWithoutCredentialsAreLeftToPrestaShop(): void
    {
        $this->entry()->intercept(['nuzivok' => 'c'], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?nuzivok=c'], [], static fn (): string => '', '/', true);

        $credentials = $this->shop->configured();
        $this->entry()->intercept(['id_product' => '1'], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/1-product.html'], [], static fn (): string => '', '/', true);
        $this->entry()->intercept([$credentials->param => 'c'], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/1-product.html?' . $credentials->param . '=c'], [], static fn (): string => '', '/', true);

        self::assertSame([], $this->shop->http->sent);
    }
}
