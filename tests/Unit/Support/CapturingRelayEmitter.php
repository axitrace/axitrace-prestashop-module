<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Support;

use Axitrace\PrestaShop\Relay\Core\RelayResponse;
use Axitrace\PrestaShop\Relay\RelayEmitterInterface;

/** Ends the "request" by throwing the answer, so a test can read it. */
final class CapturingRelayEmitter implements RelayEmitterInterface
{
    public function emit(RelayResponse $response): never
    {
        throw new EmittedRelayResponse($response);
    }
}
