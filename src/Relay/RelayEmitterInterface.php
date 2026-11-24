<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Relay\Core\RelayResponse;

/** Sends the relay answer and ends the request: nothing of the shop runs after it. */
interface RelayEmitterInterface
{
    public function emit(RelayResponse $response): never;
}
