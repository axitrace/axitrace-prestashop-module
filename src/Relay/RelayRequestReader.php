<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Relay;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Relay\Core\RelayRequest;

/**
 * Turns the raw request (the superglobals, passed in) into a {@see RelayRequest} when it is one:
 * the store's relay parameter is in the query and the path is the shop's base URI
 * (`/<base>/?<param>=<op>` or `/<base>/index.php?<param>=<op>`, the URL the SDK calls). Every other
 * request is left to PrestaShop.
 *
 * Nothing read here is trusted: the core allow-lists the op, the method, the headers and the
 * cookies it uses. The visitor address is the socket peer (REMOTE_ADDR), never a forwarding header
 * the visitor could write (security rule 3.3).
 */
final class RelayRequestReader
{
    /**
     * @param array<mixed>           $get      $_GET
     * @param array<mixed>           $server   $_SERVER
     * @param array<mixed>           $cookie   $_COOKIE
     * @param \Closure(): string     $readBody reads the raw request body (POST only)
     * @param string                 $basePath the shop's physical_uri . virtual_uri
     */
    public static function read(string $param, array $get, array $server, array $cookie, \Closure $readBody, string $basePath, bool $secure): ?RelayRequest
    {
        $op = $get[$param] ?? null;
        if (!is_string($op) || !self::isBasePath(self::string($server, 'REQUEST_URI', '/'), $basePath)) {
            return null;
        }

        $query = [];
        foreach ($get as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $query[$name] = $value;
            }
        }
        $headers = [];
        foreach ($server as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                continue;
            }
            if (str_starts_with($name, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
            } elseif ($name === 'CONTENT_TYPE') {
                $headers['content-type'] = $value;
            }
        }
        $cookies = [];
        foreach ($cookie as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $cookies[$name] = $value;
            }
        }
        $method = strtoupper(self::string($server, 'REQUEST_METHOD', 'GET'));
        $remote = self::string($server, 'REMOTE_ADDR', '');

        return new RelayRequest(
            $op,
            $method,
            $query,
            $headers,
            $cookies,
            $method === 'POST' ? $readBody() : '',
            filter_var($remote, \FILTER_VALIDATE_IP) !== false ? $remote : '',
            $secure,
        );
    }

    /** Reads at most one byte over the relay body limit (the core then answers 413). */
    public static function readInput(): string
    {
        $body = file_get_contents('php://input', false, null, 0, RelayRequest::MAX_BODY_BYTES + 1);

        return is_string($body) ? $body : '';
    }

    private static function isBasePath(string $uri, string $basePath): bool
    {
        $path = parse_url($uri, \PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';
        $base = '/' . trim($basePath, '/');
        $base = $base === '/' ? '' : $base;

        return in_array(rtrim($path, '/'), [$base, $base . '/index.php'], true);
    }

    /**
     * @param array<mixed> $server
     */
    private static function string(array $server, string $name, string $default): string
    {
        $value = $server[$name] ?? null;

        return is_string($value) ? $value : $default;
    }
}
