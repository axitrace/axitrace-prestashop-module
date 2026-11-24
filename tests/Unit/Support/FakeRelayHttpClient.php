<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Support;

use Axitrace\PrestaShop\Relay\Core\OutboundRequest;
use Axitrace\PrestaShop\Relay\Core\OutboundResponse;
use Axitrace\PrestaShop\Relay\Core\RelayTransportException;
use Axitrace\PrestaShop\Relay\RelayHttpClientInterface;

/** Records the relay's outbound requests and answers from a queue (default: 200 `{}`). */
final class FakeRelayHttpClient implements RelayHttpClientInterface
{
    /** @var list<OutboundRequest> */
    public array $sent = [];

    /** @var list<OutboundResponse|RelayTransportException> */
    public array $answers = [];

    public function send(OutboundRequest $request): OutboundResponse
    {
        $this->sent[] = $request;
        $answer = array_shift($this->answers) ?? new OutboundResponse(200, ['content-type' => 'application/json'], '{}');
        if ($answer instanceof RelayTransportException) {
            throw $answer;
        }

        return $answer;
    }
}
