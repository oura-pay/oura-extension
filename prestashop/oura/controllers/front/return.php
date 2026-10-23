<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class OuraReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $q = $_GET;
        if (!$this->module->getApi()->verifyReturn($q)) {
            header('HTTP/1.1 400 Bad Request');
            exit('Invalid Oura signature');
        }

        $payment_id = (string) $q['payment_id'];
        $status = (string) $q['status'];
        $this->module->finalize($payment_id, $status);

        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'oura_payment` WHERE payment_id = \'' . pSQL($payment_id) . '\''
        );

        if ($status === 'succeeded' && $row && !empty($row['id_order'])) {
            Tools::redirect('index.php?controller=order-confirmation'
                . '&id_cart=' . (int) $row['id_cart']
                . '&id_module=' . (int) $this->module->id
                . '&id_order=' . (int) $row['id_order']
                . '&key=' . urlencode($row['secure_key']));
        }

        $this->errors[] = $this->module->l('Your payment was not completed. Please try again.');
        $this->redirectWithNotifications('index.php?controller=order&step=1');
    }
}
