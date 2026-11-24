<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Relay;

use Axitrace\PrestaShop\Config\EndpointResolver;
use Axitrace\PrestaShop\Config\ModuleConfig;
use Axitrace\PrestaShop\Relay\Core\OutboundResponse;
use Axitrace\PrestaShop\Relay\Core\ProxySigner;
use Axitrace\PrestaShop\Relay\Core\RelayHandler;
use Axitrace\PrestaShop\Relay\Core\RelayRequest;
use Axitrace\PrestaShop\Relay\Core\RelayTransportException;
use Axitrace\PrestaShop\Relay\Core\SelfThrottle;
use Axitrace\PrestaShop\Relay\PrestaShopRelayAdapter;
use Axitrace\PrestaShop\Tests\Unit\Support\FakeEnvironment;
use Axitrace\PrestaShop\Tests\Unit\Support\RelayFixture;
use PHPUnit\Framework\TestCase;

/**
 * The PrestaShop side of the shop-domain relay: when it is on, where it forwards, how it signs
 * and where its self-throttle state lives.
 */
final class PrestaShopRelayAdapterTest extends TestCase
{
    private RelayFixture $shop;

    protected function setUp(): void
    {
        $this->shop = new RelayFixture();
    }

    private static function send(string $body = '{"event":"page.view"}'): RelayRequest
    {
        return new RelayRequest('s', 'POST', ['nuzivok' => 's'], ['user-agent' => 'Mozilla/5.0', 'content-type' => 'application/json', 'cookie' => 'PrestaShop-1=x'], ['vt_vid' => 'vid_abcdefgh12', 'PrestaShop-1' => 'session'], $body, '203.0.113.7', true);
    }

    public function testTheRelayIsOnOnlyWithPublicKeySecretKeyAndCredentials(): void
    {
        self::assertFalse($this->shop->adapter()->relayConfig()->isEnabled(), 'nothing configured');

        $credentials = $this->shop->configured();
        $config = $this->shop->adapter()->relayConfig();
        self::assertTrue($config->isEnabled());
        self::assertSame($credentials->key, $config->relayKey);
        self::assertSame(RelayFixture::PK, $config->publicKey);

        $this->shop->store->setGlobal(ModuleConfig::SECRET_KEY, '');
        self::assertFalse($this->shop->adapter()->relayConfig()->isEnabled(), 'without the secret key the relay key was never claimed');
    }

    public function testItForwardsOnlyToStatOrTheDeveloperOverrideNeverTheTrackingDomain(): void
    {
        $this->shop->configured();
        $this->shop->store->setGlobal(ModuleConfig::TRACKING_DOMAIN, 'pixel.shop.example');

        self::assertSame(EndpointResolver::DEFAULT_BASE_URL, $this->shop->adapter()->relayConfig()->ingestionBase);
        self::assertSame(EndpointResolver::DEFAULT_BASE_URL, $this->shop->adapter(new FakeEnvironment(false, [EndpointResolver::ENV_API_OVERRIDE => 'http://ingestion:8080']))->relayConfig()->ingestionBase, 'no override outside dev mode');
        self::assertSame('http://ingestion:8080', $this->shop->adapter(new FakeEnvironment(true, [EndpointResolver::ENV_API_OVERRIDE => 'http://ingestion:8080/']))->relayConfig()->ingestionBase);
    }

    public function testASendIsSignedForwardedAndKeepsTheVisitorCookie(): void
    {
        $credentials = $this->shop->configured();

        $answer = (new RelayHandler($this->shop->adapter()))->handle(self::send());

        self::assertSame(200, $answer->status);
        self::assertCount(1, $this->shop->http->sent);
        $sent = $this->shop->http->sent[0];
        self::assertSame('https://stat.axitrace.com/track', $sent->url);
        self::assertSame('vt_vid=vid_abcdefgh12', $sent->headers['Cookie'], 'the shop session cookie never leaves the shop');
        self::assertSame('203.0.113.7', $sent->headers[ProxySigner::HEADER_IP]);
        $timestamp = (string) $this->shop->clock->now()->getTimestamp();
        self::assertSame(ProxySigner::sign($credentials->key, RelayFixture::PK, $timestamp, '203.0.113.7', 'POST', '/track', '{"event":"page.view"}'), $sent->headers[ProxySigner::HEADER_SIGNATURE]);
        self::assertStringStartsWith('vt_vid=vid_abcdefgh12;', (string) $answer->header('Set-Cookie'));
    }

    public function testTheSelfThrottleStateLivesInOneGlobalValue(): void
    {
        $this->shop->configured();
        $handler = new RelayHandler($this->shop->adapter());
        $statuses = [];
        for ($i = 0; $i <= SelfThrottle::FAILURE_LIMIT; ++$i) {
            $this->shop->http->answers[] = new RelayTransportException('timeout');
            $statuses[] = $handler->handle(self::send())->status;
        }

        self::assertSame(array_fill(0, SelfThrottle::FAILURE_LIMIT + 1, 503), $statuses);
        self::assertCount(SelfThrottle::FAILURE_LIMIT, $this->shop->http->sent, 'throttled: no outbound call');
        $names = $this->shop->store->namesWithPrefix(ModuleConfig::RELAY_CACHE_PREFIX);
        self::assertCount(1, $names);
        self::assertCount(SelfThrottle::FAILURE_LIMIT, $this->shop->logger->errors, 'each failure is logged');

        $this->shop->clock->now = $this->shop->clock->now->modify('+' . (SelfThrottle::WINDOW_SECONDS + 1) . ' seconds');
        $this->shop->http->answers = [new OutboundResponse(200, [], '{}')];
        self::assertSame(200, $handler->handle(self::send())->status, 'the window passed');
    }

    public function testRandomBytesComeFromTheSecureSource(): void
    {
        self::assertSame(str_repeat("\xab", 32), $this->shop->adapter()->randomBytes(32));
    }

    public function testTheLibraryIsTheReleaseBundlePath(): void
    {
        self::assertStringEndsWith('/' . PrestaShopRelayAdapter::LIBRARY_RELATIVE_PATH, PrestaShopRelayAdapter::libraryFile());
        self::assertSame(is_file(PrestaShopRelayAdapter::libraryFile()), PrestaShopRelayAdapter::isLibraryBundled());
    }
}
