<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Adapter;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Relay\Core\RelayResponse;
use Axitrace\PrestaShop\Relay\RelayEmitterInterface;

/**
 * Emits a relay answer from `actionDispatcherBefore`, before any controller runs, and exits.
 *
 * The storefront cookie PrestaShop created in config.inc.php is told not to write itself: its
 * destructor would otherwise add the shop's own Set-Cookie to a relay answer (a `c` GET answer
 * that a page cache may store must never carry one, decision A15). Output buffered before the
 * hook (a stray BOM, a notice) is dropped so the answer body is exactly the relay body.
 */
final class PrestaShopRelayEmitter implements RelayEmitterInterface
{
    public function emit(RelayResponse $response): never
    {
        $context = \Context::getContext();
        $cookie = $context instanceof \Context ? $context->cookie : null;
        if ($cookie instanceof \Cookie) {
            $cookie->disallowWriting();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header_remove('Set-Cookie');
            http_response_code($response->status);
            header('X-Robots-Tag: noindex');
            foreach ($response->headers as [$name, $value]) {
                header($name . ': ' . $value, strcasecmp($name, 'Set-Cookie') !== 0);
            }
        }
        echo $response->body;
        exit;
    }
}
