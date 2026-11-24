<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Support;

use Axitrace\PrestaShop\Relay\Core\RelayResponse;

/** Thrown by {@see CapturingRelayEmitter} in place of ending the request. */
final class EmittedRelayResponse extends \RuntimeException
{
    public function __construct(public readonly RelayResponse $response)
    {
        parent::__construct('relay answer emitted');
    }
}
