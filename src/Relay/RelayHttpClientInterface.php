<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Relay\Core\OutboundRequest;
use Axitrace\PrestaShop\Relay\Core\OutboundResponse;
use Axitrace\PrestaShop\Relay\Core\RelayTransportException;

/**
 * The relay's one outbound call: a request to AxiTrace ingestion with the relay timeouts
 * (OutboundRequest::CONNECT_TIMEOUT_MS / TOTAL_TIMEOUT_MS), never following a redirect.
 */
interface RelayHttpClientInterface
{
    /**
     * @throws RelayTransportException when no HTTP answer arrived (DNS, connect, TLS, timeout)
     */
    public function send(OutboundRequest $request): OutboundResponse;
}
