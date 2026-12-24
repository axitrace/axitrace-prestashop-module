<?php

declare(strict_types=1);

namespace Axitrace\PrestaShop\Tests\Unit\Controller;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** The status answer must not carry PrestaShop's cookie, which holds the cart and the login. */
final class StatusControllerCookieTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheCookieIsLockedBeforePrestaShopTouchesIt(): void
    {
        $sent = require __DIR__ . '/../../fixtures/ps/status-controller-init.php';

        self::assertSame(['core' => ['id_currency' => 1], 'status' => []], $sent);
    }
}
