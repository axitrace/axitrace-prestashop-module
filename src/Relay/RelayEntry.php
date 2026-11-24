<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Domain\StoreDomainClaimTrigger;
use Axitrace\PrestaShop\Relay\Core\RelayCredentialsProvisioner;
use Axitrace\PrestaShop\Relay\Core\RelayHandler;

/**
 * Wires the shop-domain relay into PrestaShop's `actionDispatcherBefore` hook, which runs on every
 * request after routing and before any controller is instantiated: no cart, no session, no
 * maintenance page, no template.
 *
 * - `provision()`: makes sure relay credentials exist (install, and the first request after an
 *   upgrade: an upgrade script cannot load module classes, see UpgradeScriptsTest). Fresh
 *   credentials make the next request claim the store domains again, so AxiTrace receives the relay
 *   key and the next proof activates it.
 * - `intercept()`: a storefront request to the shop's base URL carrying the relay parameter is
 *   answered by the shared relay core and the request ends there; every other request returns.
 */
final class RelayEntry
{
    public function __construct(
        private readonly RelaySettings $settings,
        private readonly PrestaShopRelayAdapter $adapter,
        private readonly StoreDomainClaimTrigger $claimTrigger,
    ) {
    }

    public function provision(): void
    {
        [, $generated] = (new RelayCredentialsProvisioner($this->adapter))->ensure();
        if ($generated) {
            $this->claimTrigger->claimSoon();
        }
    }

    /**
     * @param array<mixed>       $get      $_GET
     * @param array<mixed>       $server   $_SERVER
     * @param array<mixed>       $cookie   $_COOKIE
     * @param \Closure(): string $readBody
     */
    public function intercept(array $get, array $server, array $cookie, \Closure $readBody, string $basePath, bool $secure): void
    {
        $credentials = $this->settings->load();
        if ($credentials === null) {
            return;
        }
        $request = RelayRequestReader::read($credentials->param, $get, $server, $cookie, $readBody, $basePath, $secure);
        if ($request !== null) {
            (new RelayHandler($this->adapter))->run($request);
        }
    }
}
