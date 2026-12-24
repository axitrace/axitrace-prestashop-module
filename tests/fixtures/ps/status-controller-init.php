<?php

declare(strict_types=1);

// Runs init() of controllers/front/status.php and returns what its cookie would send to the browser.
// PrestaShop's front controller and cookie are reduced to what decides whether an answer carries the cookie
// (classes/Cookie.php and classes/controller/FrontController.php, the same in 8.0, 8.2 and 9.0):
// init() sets the currency, and a cookie that was changed writes itself.

class Cookie
{
    private bool $allowWriting = true;

    /** @var array<string, mixed> */
    private array $changed = [];

    public function disallowWriting(): void
    {
        $this->allowWriting = false;
    }

    public function __set(string $name, mixed $value): void
    {
        $this->changed[$name] = $value;
    }

    /** @return array<string, mixed> what write() puts into the Set-Cookie header */
    public function sent(): array
    {
        return $this->allowWriting ? $this->changed : [];
    }
}

class ModuleFrontController
{
    /** @var object{cookie: Cookie} */
    public object $context;

    public function __construct()
    {
        $this->context = (object) ['cookie' => new Cookie()];
    }

    public function init(): void
    {
        $this->context->cookie->__set('id_currency', 1);
    }
}

require_once __DIR__ . '/../../../controllers/front/status.php';

/** @var class-string<ModuleFrontController> $status */
$status = implode('', ['AxitraceStatus', 'ModuleFrontController']);
$core = new ModuleFrontController();
$core->init();
$controller = new $status();
$controller->init();

return ['core' => $core->context->cookie->sent(), 'status' => $controller->context->cookie->sent()];
