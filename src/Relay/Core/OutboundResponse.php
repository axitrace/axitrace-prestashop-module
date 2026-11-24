<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay\Core;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Ingestion's answer as the platform HTTP client received it. Header names lower-case. */
final class OutboundResponse
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
