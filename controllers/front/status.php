<?php
/**
 * AxiTrace for PrestaShop.
 *
 * @author    AxiTrace
 * @copyright AxiTrace
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

use Axitrace\PrestaShop\Config\ShopScope;
use Axitrace\PrestaShop\Hook\Front\StatusResponder;
use Axitrace\PrestaShop\ModuleServices;

/**
 * GET /module/axitrace/status -> {"tracked": true|false}, never cached. The storefront script asks
 * it before loading the SDK when customer groups are excluded from tracking, so the cacheable page
 * HTML never carries anything about the visitor.
 */
class AxitraceStatusModuleFrontController extends ModuleFrontController
{
    /** @var Axitrace */
    public $module;

    /**
     * This answer never writes PrestaShop's storefront cookie. That cookie carries the cart and the
     * login: on a page from a page cache a new visitor has none yet, and the one of this request
     * (without a cart) could reach the browser after the one of an add to cart, and empty the cart.
     */
    public function init(): void
    {
        $cookie = $this->context->cookie;
        if ($cookie instanceof Cookie) {
            $cookie->disallowWriting();
        }
        parent::init();
    }

    public function initContent(): void
    {
        // No template: display() writes the JSON answer.
    }

    /**
     * PrestaShop answers a request that accepts application/json in ajax mode (Controller::isAjax()
     * overrides $ajax in the constructor) and then calls displayAjax(), never display(): without this
     * such a request got an empty text/html 200. axitrace-storefront.js sends that header, so the customer group
     * exclusion never took effect in the browser (the script fails open).
     */
    public function displayAjax(): void
    {
        $this->display();
    }

    public function display(): bool
    {
        if (!headers_sent()) {
            header_remove('Set-Cookie');
        }
        foreach (StatusResponder::HEADERS as $name => $value) {
            header($name . ': ' . $value);
        }

        $customer = $this->context->customer;
        $groupId = $customer instanceof Customer && $customer->isLogged() ? (int) $customer->id_default_group : null;

        try {
            $body = (new ModuleServices($this->module))->statusResponder()->body($groupId, ShopScope::context());
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog(sprintf('AxiTrace: status controller failed (%s: %s)', $e::class, $e->getMessage()), 3, null, 'Axitrace', null, false);
            http_response_code(500);
            $body = '{"tracked":false,"error":"status_unavailable"}';
        }

        $this->ajaxRender($body);

        return true;
    }
}
