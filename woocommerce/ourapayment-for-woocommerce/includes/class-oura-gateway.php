<?php
if (!defined('ABSPATH')) {
    exit;
}

class Oura_Gateway extends WC_Payment_Gateway {

    public function __construct() {
        $this->id                 = 'oura';
        $this->method_title       = 'OuraPayment';
        $this->method_description = __('Accept eSewa, Khalti and Fonepay, plus connectIPS, mobile banking and cards through Khalti.', 'ourapayment-for-woocommerce');
        $this->has_fields         = false;
        $this->supports           = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->enabled     = $this->get_option('enabled');
        $this->title       = $this->get_option('title', __('eSewa, Khalti or Fonepay', 'ourapayment-for-woocommerce'));
        $this->description = $this->get_option('description', __('Pay with eSewa, Khalti, Fonepay, connectIPS, mobile banking or card.', 'ourapayment-for-woocommerce'));

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        // Public callback endpoints: /?wc-api=oura_return  and  /?wc-api=oura_webhook
        add_action('woocommerce_api_oura_return', [$this, 'handle_return']);
        add_action('woocommerce_api_oura_webhook', [$this, 'handle_webhook']);
    }

    public function init_form_fields() {
        $this->form_fields = [
            'enabled' => [
                'title'   => __('Enable/Disable', 'ourapayment-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enable OuraPayment', 'ourapayment-for-woocommerce'),
                'default' => 'no',
            ],
            'title' => [
                'title'       => __('Title', 'ourapayment-for-woocommerce'),
                'type'        => 'text',
                'description' => __('Payment method name shown at checkout.', 'ourapayment-for-woocommerce'),
                'default'     => __('eSewa, Khalti or Fonepay', 'ourapayment-for-woocommerce'),
                'desc_tip'    => true,
            ],
            'description' => [
                'title'   => __('Description', 'ourapayment-for-woocommerce'),
                'type'    => 'textarea',
                'default' => __('Pay with eSewa, Khalti, Fonepay, connectIPS, mobile banking or card.', 'ourapayment-for-woocommerce'),
            ],
            'api_base' => [
                'title'       => __('API base URL', 'ourapayment-for-woocommerce'),
                'type'        => 'text',
                'description' => __('Leave as is unless OuraPayment support asks you to change it.', 'ourapayment-for-woocommerce'),
                'default'     => 'https://api.ourapayment.com',
            ],
            'secret_key' => [
                'title'       => __('Secret API key', 'ourapayment-for-woocommerce'),
                'type'        => 'password',
                'description' => __('Your sk_test_… or sk_live_… key from the OuraPayment dashboard. Stored on your server only.', 'ourapayment-for-woocommerce'),
                'default'     => '',
            ],
            'webhook_secret' => [
                'title'       => __('Webhook secret', 'ourapayment-for-woocommerce'),
                'type'        => 'password',
                'description' => __('From the OuraPayment dashboard, Webhooks. Used to check that payment confirmations come from OuraPayment.', 'ourapayment-for-woocommerce'),
                'default'     => '',
            ],
            'methods' => [
                'title'       => __('Payment methods', 'ourapayment-for-woocommerce'),
                'type'        => 'text',
                'description' => __('Comma-separated: esewa, khalti, fonepay. Checkout shows only the ones your account can take.', 'ourapayment-for-woocommerce'),
                'default'     => 'esewa,khalti,fonepay',
            ],
        ];
    }

    private function api(): Oura_API {
        return new Oura_API(
            (string) $this->get_option('api_base'),
            (string) $this->get_option('secret_key'),
            (string) $this->get_option('webhook_secret')
        );
    }

    /** Only offer Oura for NPR orders when configured. */
    public function is_available() {
        if ('yes' !== $this->enabled) {
            return false;
        }
        if (get_woocommerce_currency() !== 'NPR') {
            return false;
        }
        if (!$this->get_option('api_base') || !$this->get_option('secret_key') || !$this->get_option('webhook_secret')) {
            return false;
        }
        return true;
    }

    public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) {
            return ['result' => 'failure'];
        }
        if ($order->get_currency() !== 'NPR') {
            wc_add_notice(__('OuraPayment only takes payments in NPR.', 'ourapayment-for-woocommerce'), 'error');
            return ['result' => 'failure'];
        }

        $amount  = (int) round((float) $order->get_total() * 100); // paisa
        $methods = array_filter(array_map('trim', explode(',', (string) $this->get_option('methods', 'esewa,khalti,fonepay'))));

        $return_url = WC()->api_request_url('oura_return');

        // A buyer may come back to pay the same order again. Send them to the open payment if it is
        // still for this amount; otherwise close it and start a new one (a payment key lasts 24h, so
        // reusing the old key would return the failed or expired payment).
        $attempt = (int) $order->get_meta('_oura_attempt');
        $prev_id = (string) $order->get_meta('_oura_payment_id');
        if ($prev_id !== '') {
            try {
                $prev   = $this->api()->get_payment($prev_id);
                $status = isset($prev['status']) ? (string) $prev['status'] : '';
                if (in_array($status, ['processing', 'succeeded'], true)) {
                    wc_add_notice(__('A payment for this order is already being processed. Check your order before paying again.', 'ourapayment-for-woocommerce'), 'error');
                    return ['result' => 'failure'];
                }
                $open = in_array($status, ['created', 'pending'], true);
                $url  = (string) $order->get_meta('_oura_checkout_url');
                if ($open && (int) $prev['amount'] === $amount && $url !== '') {
                    return ['result' => 'success', 'redirect' => $url];
                }
                if ($open) {
                    $this->api()->cancel_payment($prev_id);
                }
            } catch (Exception $e) {
                /* translators: %s: error message */
                wc_add_notice(sprintf(__('Payment error: %s', 'ourapayment-for-woocommerce'), $e->getMessage()), 'error');
                return ['result' => 'failure'];
            }
            $attempt++;
        }

        try {
            $payment = $this->api()->create_payment([
                'amount'          => $amount,
                'methods'         => $methods,
                'reference'       => (string) $order->get_id(),
                /* translators: %s: order number */
                'description'     => sprintf(__('Order #%s', 'ourapayment-for-woocommerce'), $order->get_order_number()),
                'return_url'      => $return_url,
                'metadata'        => ['order_id' => $order->get_id(), 'order_key' => $order->get_order_key()],
                // Stable per order and attempt: a double click never makes two payments.
                'idempotency_key' => 'wc_' . $order->get_id() . '_' . $order->get_order_key() . ($attempt > 0 ? '_' . $attempt : ''),
            ]);
        } catch (Exception $e) {
            /* translators: %s: error message */
            wc_add_notice(sprintf(__('Payment error: %s', 'ourapayment-for-woocommerce'), $e->getMessage()), 'error');
            $order->add_order_note('OuraPayment: failed to create payment: ' . $e->getMessage());
            return ['result' => 'failure'];
        }

        $order->update_meta_data('_oura_payment_id', $payment['id']);
        $order->update_meta_data('_oura_checkout_url', $payment['checkout_url']);
        $order->update_meta_data('_oura_attempt', $attempt);
        $order->update_status('pending', __('Awaiting OuraPayment payment.', 'ourapayment-for-woocommerce'));
        $order->save();

        return ['result' => 'success', 'redirect' => $payment['checkout_url']];
    }

    /** Buyer's browser returns from Oura checkout (UX path). */
    public function handle_return() {
        $q = wp_unslash($_GET); // phpcs:ignore WordPress.Security.NonceVerification
        if (!$this->api()->verify_return($q)) {
            wp_die(esc_html__('Invalid OuraPayment signature', 'ourapayment-for-woocommerce'), 'OuraPayment', ['response' => 400]);
        }
        // Only signed fields choose the order: the payment ID is stored on the order it was created
        // for. Anything else in the URL (an order ID) could be swapped by the buyer.
        $order = $this->find_order_by_payment_id((string) $q['payment_id']);
        if (!$order) {
            wp_die(esc_html__('Order not found', 'ourapayment-for-woocommerce'), 'OuraPayment', ['response' => 404]);
        }

        $this->finalize_order($order, (string) $q['status'], (int) $q['amount']);

        if ($q['status'] === 'succeeded') {
            wp_safe_redirect($this->get_return_url($order));
        } else {
            wc_add_notice(__('Your payment was not completed. Please try again.', 'ourapayment-for-woocommerce'), 'error');
            wp_safe_redirect(wc_get_checkout_url());
        }
        exit;
    }

    /** Authoritative server-to-server confirmation from Oura. */
    public function handle_webhook() {
        $raw    = file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_X_OURA_SIGNATURE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_OURA_SIGNATURE'])) : '';
        if (!$this->api()->verify_webhook((string) $raw, (string) $header)) {
            status_header(401);
            exit;
        }

        $event      = json_decode((string) $raw, true);
        $type       = isset($event['type']) ? $event['type'] : '';
        $payment_id = isset($event['data']['payment_id']) ? $event['data']['payment_id'] : (isset($event['id']) ? $event['id'] : '');

        $order = $this->find_order_by_payment_id((string) $payment_id);
        if ($order) {
            if ($type === 'payment.succeeded') {
                $this->finalize_order($order, 'succeeded', isset($event['data']['amount']) ? (int) $event['data']['amount'] : -1);
            } elseif ($type === 'payment.failed' || $type === 'payment.expired') {
                $this->finalize_order($order, $type === 'payment.expired' ? 'expired' : 'failed', 0);
            }
        }

        status_header(200);
        echo 'ok';
        exit;
    }

    private function find_order_by_payment_id(string $payment_id) {
        if ($payment_id === '') {
            return null;
        }
        $orders = wc_get_orders([
            'limit'      => 1,
            'meta_key'   => '_oura_payment_id',
            'meta_value' => $payment_id,
        ]);
        return !empty($orders) ? $orders[0] : null;
    }

    /** Idempotent: completing an already-paid order is a no-op. */
    private function finalize_order(WC_Order $order, string $status, int $amount) {
        if ($order->is_paid()) {
            return;
        }
        $expected = (int) round((float) $order->get_total() * 100); // paisa
        if ($status === 'succeeded' && $amount !== $expected) {
            /* translators: 1: paid amount in paisa, 2: order total in paisa */
            $order->update_status('on-hold', sprintf(__('OuraPayment: the paid amount (%1$d paisa) does not match the order total (%2$d paisa). Check before fulfilling.', 'ourapayment-for-woocommerce'), $amount, $expected));
        } elseif ($status === 'succeeded') {
            $order->payment_complete((string) $order->get_meta('_oura_payment_id'));
            $order->add_order_note(__('OuraPayment payment succeeded.', 'ourapayment-for-woocommerce'));
        } else {
            /* translators: %s: payment status, e.g. failed or expired */
            $order->update_status('failed', sprintf(__('OuraPayment payment %s.', 'ourapayment-for-woocommerce'), $status));
        }
    }
}
