<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Adapter\ConfigurationStoreInterface;
use Axitrace\PrestaShop\Config\ModuleConfig;
use Axitrace\PrestaShop\Config\SecretKeyVault;
use Axitrace\PrestaShop\Config\ShopScope;
use Axitrace\PrestaShop\Relay\Core\RelayCredentials;

/**
 * Storage of the shop-domain relay key and relay query parameter: two global Configuration values
 * (one relay for the whole PrestaShop installation, like the cron token). The key never reaches a
 * storefront page; the page only carries the parameter. Uninstall removes both with every other
 * AXITRACE_* value.
 */
final class RelaySettings
{
    public function __construct(
        private readonly ConfigurationStoreInterface $store,
        private readonly ModuleConfig $config,
        private readonly SecretKeyVault $vault,
    ) {
    }

    /** The stored credentials, or null when none (or malformed ones) are stored. */
    public function load(): ?RelayCredentials
    {
        return RelayCredentials::fromStored(
            $this->store->get(ModuleConfig::RELAY_KEY, 0, 0),
            $this->store->get(ModuleConfig::RELAY_PARAM, 0, 0),
        );
    }

    public function save(RelayCredentials $credentials): void
    {
        $this->store->setGlobal(ModuleConfig::RELAY_KEY, $credentials->key);
        $this->store->setGlobal(ModuleConfig::RELAY_PARAM, $credentials->param);
    }

    /**
     * The credentials when the relay may be offered for the shop: a public key, a secret key (the
     * relay key counts only in a secret-key claim) and stored credentials.
     */
    public function activeFor(ShopScope $scope): ?RelayCredentials
    {
        if ($this->config->publicKey($scope) === '' || $this->vault->read($scope)->key === null) {
            return null;
        }

        return $this->load();
    }
}
