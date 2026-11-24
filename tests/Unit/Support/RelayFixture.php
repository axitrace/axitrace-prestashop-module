<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Support;

use Axitrace\PrestaShop\Config\EndpointResolver;
use Axitrace\PrestaShop\Config\FailureRecorder;
use Axitrace\PrestaShop\Config\ModuleConfig;
use Axitrace\PrestaShop\Config\SecretKeyVault;
use Axitrace\PrestaShop\Config\ShopScope;
use Axitrace\PrestaShop\Relay\Core\RelayCredentials;
use Axitrace\PrestaShop\Relay\PrestaShopRelayAdapter;
use Axitrace\PrestaShop\Relay\RelaySettings;

/** A configured shop with the relay wired against in-memory fakes. */
final class RelayFixture
{
    public const PK = 'pk_live_0123456789abcdef0123456789abcdef';
    public const SK = 'sk_live_' . '1111111111111111111111111111111111111111111111111111111111111111';

    public readonly InMemoryConfigurationStore $store;
    public readonly SecretKeyVault $vault;
    public readonly RelaySettings $settings;
    public readonly FakeRelayHttpClient $http;
    public readonly MutableClock $clock;
    public readonly SpyLogger $logger;

    public function __construct()
    {
        $this->store = new InMemoryConfigurationStore();
        $this->vault = new SecretKeyVault($this->store, new FakeCipher(), new FailureRecorder($this->store, new SpyLogger(), new FixedClock()));
        $this->settings = new RelaySettings($this->store, new ModuleConfig($this->store), $this->vault);
        $this->http = new FakeRelayHttpClient();
        $this->clock = new MutableClock();
        $this->logger = new SpyLogger();
    }

    /** Public key, secret key and stored relay credentials: the relay is on. */
    public function configured(): RelayCredentials
    {
        $this->store->setGlobal(ModuleConfig::PUBLIC_KEY, self::PK);
        $this->vault->store(self::SK, ShopScope::context());
        $credentials = RelayCredentials::generate(str_repeat("\x07", 32), "\x00\x00\x00\x01");
        $this->settings->save($credentials);

        return $credentials;
    }

    public function adapter(?FakeEnvironment $environment = null): PrestaShopRelayAdapter
    {
        return new PrestaShopRelayAdapter(
            $this->settings,
            new ModuleConfig($this->store),
            new EndpointResolver($environment ?? new FakeEnvironment(), new FakeHostResolver()),
            $this->http,
            $this->store,
            new FixedRandom(),
            $this->clock,
            $this->logger,
            new CapturingRelayEmitter(),
            ShopScope::context(),
        );
    }
}
