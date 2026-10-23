<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class OuraWebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $auth = false;

    public function postProcess()
    {
        $raw = file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_X_OURA_SIGNATURE']) ? $_SERVER['HTTP_X_OURA_SIGNATURE'] : '';
        if (!$this->module->getApi()->verifyWebhook((string) $raw, (string) $header)) {
            header('HTTP/1.1 401 Unauthorized');
            exit;
        }

        $event = json_decode((string) $raw, true);
        $type = isset($event['type']) ? $event['type'] : '';
        $payment_id = isset($event['data']['payment_id'])
            ? $event['data']['payment_id']
            : (isset($event['id']) ? $event['id'] : '');

        if ($type === 'payment.succeeded' && $payment_id) {
            $this->module->finalize((string) $payment_id, 'succeeded');
        }
        // failed / expired: nothing to create — the customer can retry.

        header('HTTP/1.1 200 OK');
        exit('ok');
    }
}
