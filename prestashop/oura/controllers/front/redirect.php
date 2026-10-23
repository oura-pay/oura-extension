<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class OuraRedirectModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $auth = true;

    public function postProcess()
    {
        $cart = $this->context->cart;
        if (!$cart->id || !$this->module->active) {
            Tools::redirect('index.php?controller=order');
        }

        $customer = new Customer((int) $cart->id_customer);
        $currency = new Currency((int) $cart->id_currency);
        if ($currency->iso_code !== 'NPR') {
            $this->errors[] = $this->module->l('Oura only supports NPR.');
            $this->redirectWithNotifications('index.php?controller=order&step=1');
        }

        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $amount = (int) round($total * 100);

        try {
            $payment = $this->module->getApi()->createPayment(array(
                'amount' => $amount,
                'methods' => $this->module->getMethods(),
                'reference' => (string) $cart->id,
                'description' => 'Cart ' . (int) $cart->id,
                'return_url' => $this->context->link->getModuleLink($this->module->name, 'return', array(), true),
                'metadata' => array('id_cart' => (int) $cart->id),
                'idempotency_key' => 'ps_' . (int) $cart->id . '_' . $customer->secure_key,
            ));
        } catch (Exception $e) {
            $this->errors[] = $e->getMessage();
            $this->redirectWithNotifications('index.php?controller=order&step=1');
            return;
        }

        Db::getInstance()->insert(
            'oura_payment',
            array(
                'payment_id' => pSQL($payment['id']),
                'id_cart' => (int) $cart->id,
                'secure_key' => pSQL($customer->secure_key),
            ),
            false,
            true,
            Db::INSERT_IGNORE
        );

        Tools::redirect($payment['checkout_url']);
    }
}
