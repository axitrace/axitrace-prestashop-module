<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay\Core;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Ingestion could not be reached (connect failure, timeout, TLS error). */
final class RelayTransportException extends \RuntimeException
{
}
