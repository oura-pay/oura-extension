<?php
/**
 * Oura payment extension for OpenCart 3.x (catalog).
 * Self-hosted — no approval gate. Implements the shared Oura contract.
 */
class ControllerExtensionPaymentOura extends Controller
{
    public function index()
    {
        $this->load->language('extension/payment/oura');
        $data['button_confirm'] = $this->language->get('button_confirm');
        $data['action'] = $this->url->link('extension/payment/oura/confirm', '', true);
        return $this->load->view('extension/payment/oura', $data);
    }

    /** AJAX: create the Oura payment, return the checkout URL to redirect to. */
    public function confirm()
    {
        $this->load->language('extension/payment/oura');
        $json = array();

        if (!isset($this->session->data['order_id'])) {
            $json['error'] = $this->language->get('error_order');
            $this->respondJson($json);
            return;
        }

        $this->load->model('checkout/order');
        $order = $this->model_checkout_order->getOrder($this->session->data['order_id']);

        if (!$order || $order['currency_code'] !== 'NPR') {
            $json['error'] = $this->language->get('error_currency');
            $this->respondJson($json);
            return;
        }

        $amount = (int) round((float) $order['total'] * 100); // NPR paisa
        $methods = array_filter(array_map('trim', explode(',', (string) $this->config->get('payment_oura_methods'))));
        if (!$methods) {
            $methods = array('esewa', 'khalti', 'fonepay');
        }

        try {
            $payment = $this->ouraCreate(array(
                'amount' => $amount,
                'methods' => $methods,
                'reference' => (string) $order['order_id'],
                'description' => 'Order ' . $order['order_id'],
                'return_url' => $this->url->link('extension/payment/oura/callback', '', true),
                'metadata' => array('order_id' => $order['order_id']),
                'idempotency_key' => 'oc_' . $order['order_id'],
            ));
        } catch (Exception $e) {
            $json['error'] = $e->getMessage();
            $this->respondJson($json);
            return;
        }

        $this->db->query(
            "INSERT IGNORE INTO `" . DB_PREFIX . "oura_payment` SET "
            . "`payment_id` = '" . $this->db->escape($payment['id']) . "', "
            . "`order_id` = '" . (int) $order['order_id'] . "'"
        );

        $json['redirect'] = $payment['checkout_url'];
        $this->respondJson($json);
    }

    /** Browser return from Oura checkout. */
    public function callback()
    {
        $q = $this->request->get;
        if (!$this->ouraVerifyReturn($q)) {
            $this->response->addHeader('HTTP/1.1 400 Bad Request');
            $this->response->setOutput('Invalid Oura signature');
            return;
        }

        $payment_id = (string) $q['payment_id'];
        $status = (string) $q['status'];
        $order_id = $this->lookupOrderId($payment_id);
        if ($order_id) {
            $this->finalize($order_id, $status, $payment_id);
        }

        if ($status === 'succeeded') {
            $this->response->redirect($this->url->link('checkout/success', '', true));
        } else {
            $this->response->redirect($this->url->link('checkout/checkout', '', true));
        }
    }

    /** Authoritative server-to-server webhook from Oura. */
    public function webhook()
    {
        $raw = file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_X_OURA_SIGNATURE']) ? $_SERVER['HTTP_X_OURA_SIGNATURE'] : '';
        if (!$this->ouraVerifyWebhook((string) $raw, (string) $header)) {
            $this->response->addHeader('HTTP/1.1 401 Unauthorized');
            return;
        }

        $event = json_decode((string) $raw, true);
        $type = isset($event['type']) ? $event['type'] : '';
        $payment_id = isset($event['data']['payment_id'])
            ? $event['data']['payment_id']
            : (isset($event['id']) ? $event['id'] : '');

        $order_id = $this->lookupOrderId((string) $payment_id);
        if ($order_id) {
            if ($type === 'payment.succeeded') {
                $this->finalize($order_id, 'succeeded', (string) $payment_id);
            } elseif ($type === 'payment.failed' || $type === 'payment.expired') {
                $this->finalize($order_id, 'failed', (string) $payment_id);
            }
        }

        $this->response->addHeader('HTTP/1.1 200 OK');
        $this->response->setOutput('ok');
    }

    private function lookupOrderId($payment_id)
    {
        if ($payment_id === '') {
            return 0;
        }
        $row = $this->db->query(
            "SELECT `order_id` FROM `" . DB_PREFIX . "oura_payment` WHERE `payment_id` = '" . $this->db->escape($payment_id) . "'"
        );
        return $row->num_rows ? (int) $row->row['order_id'] : 0;
    }

    /** Idempotent: addOrderHistory only when the order is still unconfirmed (status 0). */
    private function finalize($order_id, $status, $payment_id)
    {
        $this->load->model('checkout/order');
        $order = $this->model_checkout_order->getOrder($order_id);
        if (!$order || (int) $order['order_status_id'] !== 0) {
            return; // already confirmed/finalized
        }
        if ($status === 'succeeded') {
            $status_id = (int) $this->config->get('payment_oura_order_status_id');
            if (!$status_id) {
                $status_id = 2; // Processing
            }
            $this->model_checkout_order->addOrderHistory($order_id, $status_id, 'Oura payment ' . $payment_id, false);
        } else {
            $this->model_checkout_order->addOrderHistory($order_id, 10, 'Oura payment ' . $status, false); // 10 = Failed
        }
    }

    private function respondJson($json)
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    // --- Oura API + signature verification (mirrors oura-backend) ---

    private function ouraCreate(array $args)
    {
        $base = rtrim((string) $this->config->get('payment_oura_api_base'), '/');
        $body = array(
            'amount' => (int) $args['amount'],
            'currency' => 'NPR',
            'methods' => array_values($args['methods']),
            'reference' => (string) $args['reference'],
            'return_url' => (string) $args['return_url'],
            'description' => (string) $args['description'],
            'metadata' => $args['metadata'],
        );
        $ch = curl_init($base . '/v1/payments');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . (string) $this->config->get('payment_oura_secret_key'),
                'Content-Type: application/json',
                'Idempotency-Key: ' . (string) $args['idempotency_key'],
            ),
            CURLOPT_POSTFIELDS => json_encode($body),
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch); // a no-op since PHP 8, deprecated in 8.5
        }

        if ($raw === false) {
            throw new Exception('Oura request failed: ' . $err);
        }
        $json = json_decode($raw, true);
        if ($code !== 201 || !is_array($json) || empty($json['checkout_url'])) {
            throw new Exception('Oura create payment failed (' . $code . ')');
        }
        return $json;
    }

    private function ouraVerifyWebhook($rawBody, $header, $tolerance = 300)
    {
        if ($header === '') {
            return false;
        }
        $parts = array();
        foreach (explode(',', $header) as $kv) {
            $pair = array_pad(explode('=', $kv, 2), 2, '');
            $parts[$pair[0]] = $pair[1];
        }
        $t = isset($parts['t']) ? (int) $parts['t'] : 0;
        if ($t <= 0 || abs(time() - $t) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', $t . '.' . $rawBody, (string) $this->config->get('payment_oura_webhook_secret'));
        return hash_equals($expected, isset($parts['v1']) ? $parts['v1'] : '');
    }

    private function ouraVerifyReturn(array $q, $tolerance = 600)
    {
        $t = isset($q['timestamp']) ? (int) $q['timestamp'] : 0;
        if ($t <= 0 || abs(time() - $t) > $tolerance) {
            return false;
        }
        $canonical = implode('|', array(
            isset($q['payment_id']) ? $q['payment_id'] : '',
            isset($q['status']) ? $q['status'] : '',
            isset($q['amount']) ? $q['amount'] : '',
            isset($q['currency']) ? $q['currency'] : '',
            isset($q['method']) ? $q['method'] : '',
            isset($q['reference']) ? $q['reference'] : '',
            isset($q['timestamp']) ? $q['timestamp'] : '',
        ));
        $expected = hash_hmac('sha256', $canonical, (string) $this->config->get('payment_oura_webhook_secret'));
        return hash_equals($expected, isset($q['signature']) ? $q['signature'] : '');
    }
}
