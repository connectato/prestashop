<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Pickup\ChoiceToken;
use Connectato\PrestaShop\Pickup\PointChoices;
use Connectato\PrestaShop\Pickup\Texts;

/**
 * Where the checkout's map box saves the point the buyer picks (design
 * 2.4): a JSON POST `{token, option, point}` (`point` null when the map
 * emptied its choice), for the cart of the buyer's own session, never one
 * the request names; the token, bound to that cart, compared with
 * `hash_equals`. Answers JSON: 204 saved, 4xx with `error` in the shop's
 * language.
 */
class ConnectatoPickupModuleFrontController extends ModuleFrontController
{
    /** @var Connectato */
    public $module;

    /**
     * @return void
     */
    public function postProcess()
    {
        $texts = $this->module->service(Texts::class);
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : '';
        $type = isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE']) ? strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'])[0])) : '';

        if ($method !== 'POST') {
            $this->answer(405, $texts->notSaved());
        }

        // Only a script of the shop's own page sends JSON: a form of another site cannot.
        if ($type !== 'application/json') {
            $this->answer(415, $texts->notSaved());
        }

        $body = json_decode((string) file_get_contents('php://input'), true);
        $cart = $this->context->cart;

        if (!$cart instanceof Cart || $this->context->shop === null
            || !is_array($body) || !$this->module->service(ChoiceToken::class)->matches((int) $this->context->shop->id, (int) $cart->id, isset($body['token']) ? $body['token'] : null)) {
            $this->answer(403, $texts->notSaved());
        }

        if (!isset($body['option']) || !is_string($body['option']) || !array_key_exists('point', $body)) {
            $this->answer(400, $texts->notSaved());
        }

        $choices = $this->module->service(PointChoices::class);

        try {
            $result = $body['point'] === null ? $choices->clear($cart, $body['option']) : $choices->choose($cart, $body['option'], $body['point']);
        } catch (Exception $exception) {
            PrestaShopLogger::addLog('Connectato: the pickup point of the cart ' . (int) $cart->id . ' was not saved: ' . $exception->getMessage(), 3, null, 'Cart', (int) $cart->id, true);
            $this->answer(500, $texts->notSaved());
        }

        if ($result === PointChoices::INVALID_POINT) {
            $this->answer(422, $texts->invalidPoint());
        }

        if ($result !== PointChoices::SAVED) {
            $this->answer(404, $texts->invalidPoint());
        }

        $this->answer(204);
    }

    /**
     * @param int $status
     * @param string|null $error
     *
     * @return never
     */
    private function answer($status, $error = null)
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');

        if ($error !== null) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $error]);
        }

        exit;
    }
}
