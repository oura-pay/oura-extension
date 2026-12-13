<?php
/**
 * Oura API client + signature verification.
 * Mirrors oura-backend/src/lib/signing.ts and returnSignature.ts.
 * Framework-agnostic (cURL) so the same crypto is reused across PHP platforms.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class OuraApi
{
    /** @var string */
    private $apiBase;
    /** @var string */
    private $secretKey;
    /** @var string */
    private $webhookSecret;

    public function __construct($apiBase, $secretKey, $webhookSecret)
    {
        $this->apiBase = rtrim((string) $apiBase, '/');
        $this->secretKey = (string) $secretKey;
        $this->webhookSecret = (string) $webhookSecret;
    }

    /**
     * @throws Exception on non-201
     * @return array decoded payment (includes checkout_url)
     */
    public function createPayment(array $args)
    {
        $body = array(
            'amount' => (int) $args['amount'],
            'currency' => 'NPR',
            'methods' => array_values($args['methods']),
            'reference' => (string) $args['reference'],
            'return_url' => (string) $args['return_url'],
        );
        if (!empty($args['description'])) {
            $body['description'] = (string) $args['description'];
        }
        if (!empty($args['metadata'])) {
            $body['metadata'] = $args['metadata'];
        }

        $ch = curl_init($this->apiBase . '/v1/payments');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $this->secretKey,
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
            $msg = is_array($json) && isset($json['message']) ? $json['message'] : 'Unexpected response';
            throw new Exception('Oura create payment failed (' . $code . '): ' . $msg);
        }
        return $json;
    }

    /** Verify X-Oura-Signature header (`t=<unix>,v1=<hex>`) over the raw body. */
    public function verifyWebhook($rawBody, $header, $tolerance = 300)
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
        $expected = hash_hmac('sha256', $t . '.' . $rawBody, $this->webhookSecret);
        return hash_equals($expected, isset($parts['v1']) ? $parts['v1'] : '');
    }

    /** Verify Oura's signed return-URL query params. */
    public function verifyReturn(array $q, $tolerance = 600)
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
        $expected = hash_hmac('sha256', $canonical, $this->webhookSecret);
        return hash_equals($expected, isset($q['signature']) ? $q['signature'] : '');
    }
}
