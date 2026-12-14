<?php
/**
 * Oura payment module for PrestaShop 1.7 / 8.
 * Self-hosted — no approval gate. Implements the shared Oura contract.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/OuraApi.php';

class Oura extends PaymentModule
{
    public function __construct()
    {
        $this->name = 'oura';
        $this->tab = 'payments_gateways';
        $this->version = '0.1.0';
        $this->author = 'OuraPayment';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array('min' => '1.7', 'max' => _PS_VERSION_);
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = $this->l('OuraPayment');
        $this->description = $this->l('Accept eSewa, Khalti and Fonepay, plus connectIPS, mobile banking and cards through Khalti.');
    }

    public function install()
    {
        return parent::install()
            && Configuration::updateValue('OURA_API_BASE', 'https://api.ourapayment.com')
            && $this->registerHook('paymentOptions')
            && $this->registerHook('paymentReturn')
            && $this->installDb();
    }

    public function uninstall()
    {
        return parent::uninstall();
    }

    private function installDb()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'oura_payment` (
            `payment_id` VARCHAR(64) NOT NULL,
            `id_cart` INT UNSIGNED NOT NULL,
            `secure_key` VARCHAR(64) NOT NULL,
            `id_order` INT UNSIGNED DEFAULT NULL,
            PRIMARY KEY (`payment_id`),
            KEY `id_cart` (`id_cart`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';
        return Db::getInstance()->execute($sql);
    }

    public function getApi()
    {
        return new OuraApi(
            Configuration::get('OURA_API_BASE'),
            Configuration::get('OURA_SECRET_KEY'),
            Configuration::get('OURA_WEBHOOK_SECRET')
        );
    }

    public function getMethods()
    {
        $raw = Configuration::get('OURA_METHODS');
        if (!$raw) {
            $raw = 'esewa,khalti,fonepay';
        }
        return array_filter(array_map('trim', explode(',', $raw)));
    }

    /** Settings form in the back office. */
    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submitOura')) {
            Configuration::updateValue('OURA_API_BASE', rtrim(trim(Tools::getValue('OURA_API_BASE')), '/'));
            Configuration::updateValue('OURA_SECRET_KEY', trim(Tools::getValue('OURA_SECRET_KEY')));
            Configuration::updateValue('OURA_WEBHOOK_SECRET', trim(Tools::getValue('OURA_WEBHOOK_SECRET')));
            Configuration::updateValue('OURA_METHODS', trim(Tools::getValue('OURA_METHODS')));
            $output .= $this->displayConfirmation($this->l('Settings updated'));
        }
        return $output . $this->renderForm();
    }

    private function renderForm()
    {
        $fields_form = array(
            'form' => array(
                'legend' => array('title' => $this->l('Oura settings')),
                'input' => array(
                    array('type' => 'text', 'label' => $this->l('API base URL'), 'name' => 'OURA_API_BASE', 'desc' => $this->l('Leave the default unless OuraPayment support asks you to change it.')),
                    array('type' => 'password', 'label' => $this->l('Secret API key'), 'name' => 'OURA_SECRET_KEY'),
                    array('type' => 'password', 'label' => $this->l('Webhook secret'), 'name' => 'OURA_WEBHOOK_SECRET'),
                    array('type' => 'text', 'label' => $this->l('Methods (csv)'), 'name' => 'OURA_METHODS'),
                ),
                'submit' => array('title' => $this->l('Save'), 'name' => 'submitOura'),
            ),
        );

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitOura';
        $helper->fields_value = array(
            'OURA_API_BASE' => Configuration::get('OURA_API_BASE'),
            'OURA_SECRET_KEY' => Configuration::get('OURA_SECRET_KEY'),
            'OURA_WEBHOOK_SECRET' => Configuration::get('OURA_WEBHOOK_SECRET'),
            'OURA_METHODS' => Configuration::get('OURA_METHODS') ?: 'esewa,khalti,fonepay',
        );
        return $helper->generateForm(array($fields_form));
    }

    /** Offer Oura at checkout (NPR only, when configured). */
    public function hookPaymentOptions($params)
    {
        if (!$this->active) {
            return array();
        }
        $cart = $params['cart'];
        $currency = new Currency($cart->id_currency);
        if ($currency->iso_code !== 'NPR') {
            return array();
        }
        if (!Configuration::get('OURA_API_BASE') || !Configuration::get('OURA_SECRET_KEY') || !Configuration::get('OURA_WEBHOOK_SECRET')) {
            return array();
        }

        $option = new \PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $option->setCallToActionText($this->l('Pay with Oura'))
            ->setAction($this->context->link->getModuleLink($this->name, 'redirect', array(), true))
            ->setAdditionalInformation($this->l('eSewa, Khalti, Fonepay, connectIPS, mobile banking, cards'));

        return array($option);
    }

    /**
     * Idempotently turn a paid Oura payment into a PrestaShop order.
     * Safe to call from both the browser return and the authoritative webhook.
     */
    public function finalize($payment_id, $status)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'oura_payment` WHERE payment_id = \'' . pSQL($payment_id) . '\''
        );
        if (!$row) {
            return false;
        }
        if (!empty($row['id_order'])) {
            return true; // already finalized
        }
        if ($status !== 'succeeded') {
            return true; // failed/expired: no order, customer may retry
        }

        $cart = new Cart((int) $row['id_cart']);
        if (!Validate::isLoadedObject($cart)) {
            return false;
        }

        // Guard against the return + webhook racing to create two orders.
        $existing = (int) Order::getOrderByCartId((int) $cart->id);
        if ($existing) {
            Db::getInstance()->update('oura_payment', array('id_order' => $existing), 'payment_id = \'' . pSQL($payment_id) . '\'');
            return true;
        }

        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $this->validateOrder(
            (int) $cart->id,
            (int) Configuration::get('PS_OS_PAYMENT'),
            $total,
            $this->displayName,
            null,
            array('transaction_id' => $payment_id),
            (int) $cart->id_currency,
            false,
            $row['secure_key']
        );

        Db::getInstance()->update('oura_payment', array('id_order' => (int) $this->currentOrder), 'payment_id = \'' . pSQL($payment_id) . '\'');
        return true;
    }
}
