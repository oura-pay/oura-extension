<?php
/**
 * Oura payment extension for OpenCart 3.x (admin settings).
 */
class ControllerExtensionPaymentOura extends Controller
{
    private $error = array();

    public function index()
    {
        $this->load->language('extension/payment/oura');
        $this->document->setTitle($this->language->get('heading_title'));
        $this->load->model('setting/setting');

        if (($this->request->server['REQUEST_METHOD'] === 'POST') && $this->validate()) {
            $this->model_setting_setting->editSetting('payment_oura', $this->request->post);
            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true));
        }

        $fields = array(
            'payment_oura_api_base', 'payment_oura_secret_key', 'payment_oura_webhook_secret',
            'payment_oura_methods', 'payment_oura_order_status_id', 'payment_oura_status',
        );
        foreach ($fields as $f) {
            $data[$f] = isset($this->request->post[$f]) ? $this->request->post[$f] : $this->config->get($f);
        }
        if (!$data['payment_oura_methods']) {
            $data['payment_oura_methods'] = 'esewa,khalti,ime,connectips,fonepay';
        }

        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
        $data['webhook_url'] = HTTP_CATALOG . 'index.php?route=extension/payment/oura/webhook';
        $data['action'] = $this->url->link('extension/payment/oura', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);
        $data['user_token'] = $this->session->data['user_token'];
        $data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/payment/oura', $data));
    }

    public function install()
    {
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "oura_payment` (
                `payment_id` VARCHAR(64) NOT NULL,
                `order_id` INT(11) NOT NULL,
                PRIMARY KEY (`payment_id`),
                KEY `order_id` (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
        );
    }

    public function uninstall()
    {
        // Keep the mapping table for order history integrity. Drop manually if desired.
    }

    protected function validate()
    {
        if (!$this->user->hasPermission('modify', 'extension/payment/oura')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }
        return !$this->error;
    }
}
