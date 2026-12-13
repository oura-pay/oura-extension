<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Oura API client + signature verification.
 * Mirrors oura-backend/src/lib/signing.ts and returnSignature.ts exactly.
 */
class Oura_API {

    /** @var string */
    private $api_base;
    /** @var string */
    private $secret_key;
    /** @var string */
    private $webhook_secret;

    public function __construct(string $api_base, string $secret_key, string $webhook_secret) {
        $this->api_base       = rtrim($api_base, '/');
        $this->secret_key     = $secret_key;
        $this->webhook_secret = $webhook_secret;
    }

    /**
     * Create a payment. Returns the decoded Oura payment (with checkout_url).
     * @throws Exception on any non-201 response.
     */
    public function create_payment(array $args): array {
        $body = [
            'amount'     => (int) $args['amount'],          // paisa
            'currency'   => 'NPR',
            'methods'    => array_values($args['methods']),
            'reference'  => (string) $args['reference'],
            'return_url' => (string) $args['return_url'],
        ];
        if (!empty($args['description'])) {
            $body['description'] = (string) $args['description'];
        }
        if (!empty($args['metadata'])) {
            $body['metadata'] = $args['metadata'];
        }

        $response = wp_remote_post($this->api_base . '/v1/payments', [
            'timeout' => 30,
            'headers' => [
                'Authorization'   => 'Bearer ' . $this->secret_key,
                'Content-Type'    => 'application/json',
                'Idempotency-Key' => (string) $args['idempotency_key'],
            ],
            'body' => wp_json_encode($body),
        ]);

        $json = $this->decode($response, 201, 'create payment');
        if (empty($json['checkout_url'])) {
            throw new Exception('OuraPayment create payment failed: no checkout_url');
        }
        return $json;
    }

    /** Read a payment (status, amount). @throws Exception on any non-200 response. */
    public function get_payment(string $payment_id): array {
        $response = wp_remote_get($this->api_base . '/v1/payments/' . rawurlencode($payment_id), [
            'timeout' => 30,
            'headers' => ['Authorization' => 'Bearer ' . $this->secret_key],
        ]);
        return $this->decode($response, 200, 'read payment');
    }

    /** Cancel a payment that has not been paid yet. @throws Exception on any non-200 response. */
    public function cancel_payment(string $payment_id): void {
        $response = wp_remote_post($this->api_base . '/v1/payments/' . rawurlencode($payment_id) . '/cancel', [
            'timeout' => 30,
            'headers' => ['Authorization' => 'Bearer ' . $this->secret_key],
        ]);
        $this->decode($response, 200, 'cancel payment');
    }

    /** @param array|WP_Error $response */
    private function decode($response, int $expected, string $what): array {
        if (is_wp_error($response)) {
            throw new Exception(esc_html($response->get_error_message()));
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $json = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== $expected || !is_array($json)) {
            // Errors come as {"error": {"code", "message"}}.
            $msg = is_array($json) && isset($json['error']['message']) ? $json['error']['message'] : 'Unexpected response';
            throw new Exception(esc_html('OuraPayment ' . $what . ' failed (' . $code . '): ' . $msg));
        }
        return $json;
    }

    /** Verify an X-Oura-Signature header (`t=<unix>,v1=<hex>`) over the raw body. */
    public function verify_webhook(string $raw_body, string $header, int $tolerance = 300): bool {
        if ($header === '') {
            return false;
        }
        // While Oura rotates its signing secret the header carries one v1 per secret: any match is valid.
        $t  = 0;
        $v1 = [];
        foreach (explode(',', $header) as $kv) {
            $pair = array_pad(explode('=', trim($kv), 2), 2, '');
            if ($pair[0] === 't') {
                $t = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $v1[] = $pair[1];
            }
        }
        if ($t <= 0 || abs(time() - $t) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', $t . '.' . $raw_body, $this->webhook_secret);
        foreach ($v1 as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }
        return false;
    }

    /** Verify Oura's signed return-URL query params. */
    public function verify_return(array $q, int $tolerance = 600): bool {
        foreach (['payment_id', 'status', 'amount', 'currency', 'method', 'reference', 'timestamp', 'signature'] as $k) {
            if (isset($q[$k]) && !is_string($q[$k])) {
                return false; // e.g. ?status[]=… — never a valid return
            }
        }
        $t = isset($q['timestamp']) ? (int) $q['timestamp'] : 0;
        if ($t <= 0 || abs(time() - $t) > $tolerance) {
            return false;
        }
        $canonical = implode('|', [
            isset($q['payment_id']) ? $q['payment_id'] : '',
            isset($q['status']) ? $q['status'] : '',
            isset($q['amount']) ? $q['amount'] : '',
            isset($q['currency']) ? $q['currency'] : '',
            isset($q['method']) ? $q['method'] : '',
            isset($q['reference']) ? $q['reference'] : '',
            isset($q['timestamp']) ? $q['timestamp'] : '',
        ]);
        $expected = hash_hmac('sha256', $canonical, $this->webhook_secret);
        return hash_equals($expected, isset($q['signature']) ? $q['signature'] : '');
    }
}
