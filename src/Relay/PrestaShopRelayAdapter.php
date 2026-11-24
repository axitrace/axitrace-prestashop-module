<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Adapter\ClockInterface;
use Axitrace\PrestaShop\Adapter\ConfigurationStoreInterface;
use Axitrace\PrestaShop\Adapter\LoggerInterface;
use Axitrace\PrestaShop\Adapter\SecureRandomInterface;
use Axitrace\PrestaShop\Config\EndpointResolver;
use Axitrace\PrestaShop\Config\ModuleConfig;
use Axitrace\PrestaShop\Config\ShopScope;
use Axitrace\PrestaShop\Relay\Core\OutboundRequest;
use Axitrace\PrestaShop\Relay\Core\OutboundResponse;
use Axitrace\PrestaShop\Relay\Core\PlatformAdapter;
use Axitrace\PrestaShop\Relay\Core\RelayConfig;
use Axitrace\PrestaShop\Relay\Core\RelayCredentials;
use Axitrace\PrestaShop\Relay\Core\RelayResponse;

/**
 * The shop-domain relay on PrestaShop (ad-blocker plan T18, decision D9): what the shared relay
 * core needs from the platform, for the shop the request was routed to.
 *
 * The relay is on only with the shop's public key, its secret key (the relay key reaches AxiTrace
 * only in a secret-key claim) and stored relay credentials; otherwise a relay request is answered
 * 404 by the core. It forwards only to {@see EndpointResolver::relayIngestionBase()}.
 *
 * The self-throttle state lives in one global Configuration value: written only when ingestion
 * fails, read from PrestaShop's in-memory configuration cache otherwise.
 */
final class PrestaShopRelayAdapter implements PlatformAdapter
{
    /** Where the release ZIP puts the SDK build (scripts/build-zip.sh). */
    public const LIBRARY_RELATIVE_PATH = 'views/relay/sdk.min.js';

    public function __construct(
        private readonly RelaySettings $settings,
        private readonly ModuleConfig $config,
        private readonly EndpointResolver $endpoints,
        private readonly RelayHttpClientInterface $http,
        private readonly ConfigurationStoreInterface $store,
        private readonly SecureRandomInterface $random,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly RelayEmitterInterface $emitter,
        private readonly ShopScope $scope,
    ) {
    }

    /** The bundled SDK build of this module copy. */
    public static function libraryFile(): string
    {
        return dirname(__DIR__, 2) . '/' . self::LIBRARY_RELATIVE_PATH;
    }

    public static function isLibraryBundled(): bool
    {
        return is_file(self::libraryFile());
    }

    public function relayConfig(): RelayConfig
    {
        $active = $this->settings->activeFor($this->scope);

        return new RelayConfig(
            $this->config->publicKey($this->scope),
            $active !== null ? $active->key : '',
            $this->endpoints->relayIngestionBase(),
            self::libraryFile(),
        );
    }

    public function loadCredentials(): ?RelayCredentials
    {
        return $this->settings->load();
    }

    public function saveCredentials(RelayCredentials $credentials): void
    {
        $this->settings->save($credentials);
    }

    public function randomBytes(int $length): string
    {
        $bytes = hex2bin($this->random->hex(max(1, $length)));
        if ($bytes === false) {
            throw new \RuntimeException('The secure random source returned no hex string.');
        }

        return $bytes;
    }

    public function send(OutboundRequest $request): OutboundResponse
    {
        return $this->http->send($request);
    }

    /** The core's cache (only the self-throttle uses it): one global value per key. */
    public function cacheGet(string $key): ?string
    {
        $value = $this->store->get(self::cacheName($key), 0, 0);

        return $value === null || $value === '' ? null : $value;
    }

    public function cacheSet(string $key, string $value, int $ttlSeconds): void
    {
        // No expiry needed: the self-throttle drops stamps older than its window on read.
        $this->store->setGlobal(self::cacheName($key), $value);
    }

    public function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    public function logFailure(string $message): void
    {
        $this->logger->error($message);
    }

    public function emit(RelayResponse $response): never
    {
        $this->emitter->emit($response);
    }

    private static function cacheName(string $key): string
    {
        return ModuleConfig::RELAY_CACHE_PREFIX . strtoupper(substr(hash('sha256', $key), 0, 16));
    }
}
