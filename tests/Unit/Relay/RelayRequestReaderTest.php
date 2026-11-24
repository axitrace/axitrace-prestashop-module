<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Relay;

use Axitrace\PrestaShop\Relay\Core\RelayRequest;
use Axitrace\PrestaShop\Relay\RelayRequestReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which raw requests the PrestaShop relay takes over, and what it reads from them.
 */
final class RelayRequestReaderTest extends TestCase
{
    private const PARAM = 'nuzivok';

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $get
     * @param array<string, mixed> $cookie
     */
    private static function read(array $server, array $get, array $cookie = [], string $basePath = '/', string $body = '{"e":1}'): ?RelayRequest
    {
        return RelayRequestReader::read(self::PARAM, $get, $server, $cookie, static fn (): string => $body, $basePath, true);
    }

    public function testARelayRequestOnTheShopBaseUrl(): void
    {
        $request = self::read(
            [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/?nuzivok=s',
                'REMOTE_ADDR' => '203.0.113.7',
                'HTTP_USER_AGENT' => 'Mozilla/5.0 Test',
                'HTTP_X_FORWARDED_FOR' => '9.9.9.9',
                'CONTENT_TYPE' => 'application/json',
            ],
            ['nuzivok' => 's'],
            ['vt_vid' => 'vid_abcdefgh12', 'PrestaShop-abc' => 'session'],
        );

        self::assertNotNull($request);
        self::assertSame('s', $request->rawOp);
        self::assertSame('POST', $request->method);
        self::assertSame('{"e":1}', $request->body);
        self::assertSame('203.0.113.7', $request->clientIp, 'the socket peer, never X-Forwarded-For');
        self::assertSame('Mozilla/5.0 Test', $request->header('user-agent'));
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame('vid_abcdefgh12', $request->cookie('vt_vid'));
        self::assertTrue($request->secure);
    }

    public function testAGetNeverReadsTheBody(): void
    {
        $request = RelayRequestReader::read(self::PARAM, ['nuzivok' => 'c'], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?nuzivok=c'], [], static function (): string {
            throw new \LogicException('the body of a GET is never read');
        }, '/', false);

        self::assertNotNull($request);
        self::assertSame('', $request->body);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function paths(): iterable
    {
        yield 'root' => ['/?nuzivok=c', '/', true];
        yield 'index.php' => ['/index.php?nuzivok=c', '/', true];
        yield 'base uri' => ['/shop/en/?nuzivok=c', '/shop/en/', true];
        yield 'base uri without slash' => ['/shop/en?nuzivok=c', '/shop/en/', true];
        yield 'base uri index.php' => ['/shop/en/index.php?nuzivok=c', '/shop/en/', true];
        yield 'product page' => ['/3-category/1-product.html?nuzivok=c', '/', false];
        yield 'outside the base uri' => ['/?nuzivok=c', '/shop/', false];
        yield 'module controller' => ['/module/axitrace/status?nuzivok=c', '/', false];
    }

    #[DataProvider('paths')]
    public function testOnlyTheShopBaseUrlAnswers(string $uri, string $basePath, bool $relay): void
    {
        $request = self::read(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri], ['nuzivok' => 'c'], [], $basePath);

        self::assertSame($relay, $request !== null);
    }

    public function testWithoutTheParameterOrWithAnArrayValueItIsNoRelayRequest(): void
    {
        self::assertNull(self::read(['REQUEST_URI' => '/?other=c'], ['other' => 'c']));
        self::assertNull(self::read(['REQUEST_URI' => '/?nuzivok[]=c'], ['nuzivok' => ['c']]));
    }

    public function testAMalformedRemoteAddressIsNotAsserted(): void
    {
        $request = self::read(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?nuzivok=c', 'REMOTE_ADDR' => 'not-an-ip'], ['nuzivok' => 'c']);

        self::assertNotNull($request);
        self::assertSame('', $request->clientIp);
    }
}
