<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Adapter;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Relay\Core\OutboundRequest;
use Axitrace\PrestaShop\Relay\Core\OutboundResponse;
use Axitrace\PrestaShop\Relay\Core\RelayRequest;
use Axitrace\PrestaShop\Relay\Core\RelayTransportException;
use Axitrace\PrestaShop\Relay\RelayHttpClientInterface;

/**
 * cURL implementation of {@see RelayHttpClientInterface}, next to {@see HttpTransport} (PrestaShop
 * requires the curl extension).
 * Connect 1 s, total 2 s, no redirects, http(s) only; the answer body is capped at the relay's own
 * body limit.
 */
final class HttpTransportRelayClient implements RelayHttpClientInterface
{
    public function send(OutboundRequest $request): OutboundResponse
    {
        $url = $request->url;
        $method = $request->method;
        if ($url === '' || $method === '') {
            throw new RelayTransportException('No URL or method to send.');
        }
        if (!function_exists('curl_init')) {
            throw new RelayTransportException('The PHP curl extension is not available.');
        }
        $handle = curl_init();
        if ($handle === false) {
            throw new RelayTransportException('curl_init() failed.');
        }

        $lines = [];
        foreach ($request->headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $responseHeaders = [];
        $responseBody = '';

        $options = [
            \CURLOPT_URL => $url,
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => $lines,
            \CURLOPT_CONNECTTIMEOUT_MS => OutboundRequest::CONNECT_TIMEOUT_MS,
            \CURLOPT_TIMEOUT_MS => OutboundRequest::TOTAL_TIMEOUT_MS,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_NOSIGNAL => true,
            \CURLOPT_RETURNTRANSFER => false,
            \CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
            \CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$responseBody): int {
                if (strlen($responseBody) < RelayRequest::MAX_BODY_BYTES) {
                    $responseBody .= substr($chunk, 0, RelayRequest::MAX_BODY_BYTES - strlen($responseBody));
                }

                return strlen($chunk);
            },
        ];
        if ($method !== 'GET') {
            $options[\CURLOPT_POSTFIELDS] = $request->body;
        }
        curl_setopt_array($handle, $options);

        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($handle);
        $error = curl_error($handle);
        unset($handle);

        if ($ok === false || $status === 0) {
            throw new RelayTransportException(sprintf('cURL error %d: %s', $errno, $error));
        }

        return new OutboundResponse($status, $responseHeaders, $responseBody);
    }
}
