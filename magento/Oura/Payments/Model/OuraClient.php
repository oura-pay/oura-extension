<?php
namespace Oura\Payments\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;

/**
 * Oura API client + signature verification + payment_id->order map.
 * Verification mirrors oura-backend/src/lib/signing.ts and returnSignature.ts.
 */
class OuraClient
{
    /** @var ScopeConfigInterface */
    private $scopeConfig;
    /** @var EncryptorInterface */
    private $encryptor;
    /** @var Curl */
    private $curl;
    /** @var ResourceConnection */
    private $resource;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        Curl $curl,
        ResourceConnection $resource
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
        $this->curl = $curl;
        $this->resource = $resource;
    }

    private function cfg($key)
    {
        return (string) $this->scopeConfig->getValue('payment/oura/' . $key, ScopeInterface::SCOPE_STORE);
    }

    public function getApiBase()
    {
        return rtrim($this->cfg('api_base'), '/');
    }

    public function getMethods()
    {
        $raw = $this->cfg('methods');
        $methods = array_filter(array_map('trim', explode(',', $raw)));
        return $methods ?: ['esewa', 'khalti', 'ime', 'connectips', 'fonepay'];
    }

    private function secretKey()
    {
        return $this->encryptor->decrypt($this->cfg('secret_key'));
    }

    private function webhookSecret()
    {
        return $this->encryptor->decrypt($this->cfg('webhook_secret'));
    }

    /**
     * @throws \Exception on non-201
     * @return array decoded payment (includes checkout_url)
     */
    public function createPayment(array $args)
    {
        $body = [
            'amount' => (int) $args['amount'],
            'currency' => 'NPR',
            'methods' => array_values($args['methods']),
            'reference' => (string) $args['reference'],
            'return_url' => (string) $args['return_url'],
            'description' => (string) $args['description'],
            'metadata' => $args['metadata'],
        ];

        $this->curl->addHeader('Authorization', 'Bearer ' . $this->secretKey());
        $this->curl->addHeader('Content-Type', 'application/json');
        $this->curl->addHeader('Idempotency-Key', (string) $args['idempotency_key']);
        $this->curl->setTimeout(30);
        $this->curl->post($this->getApiBase() . '/v1/payments', json_encode($body));

        $code = (int) $this->curl->getStatus();
        $json = json_decode((string) $this->curl->getBody(), true);
        if ($code !== 201 || !is_array($json) || empty($json['checkout_url'])) {
            throw new \Exception('Oura create payment failed (' . $code . ')');
        }
        return $json;
    }

    public function verifyWebhook($rawBody, $header, $tolerance = 300)
    {
        if ($header === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $kv) {
            $pair = array_pad(explode('=', $kv, 2), 2, '');
            $parts[$pair[0]] = $pair[1];
        }
        $t = isset($parts['t']) ? (int) $parts['t'] : 0;
        if ($t <= 0 || abs(time() - $t) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', $t . '.' . $rawBody, $this->webhookSecret());
        return hash_equals($expected, isset($parts['v1']) ? $parts['v1'] : '');
    }

    public function verifyReturn(array $q, $tolerance = 600)
    {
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
        $expected = hash_hmac('sha256', $canonical, $this->webhookSecret());
        return hash_equals($expected, isset($q['signature']) ? $q['signature'] : '');
    }

    // --- payment_id -> order_id map ---

    public function mapPayment($paymentId, $orderId)
    {
        $conn = $this->resource->getConnection();
        $table = $this->resource->getTableName('oura_payment');
        $conn->insertOnDuplicate($table, ['payment_id' => $paymentId, 'order_id' => (int) $orderId], ['order_id']);
    }

    public function lookupOrderId($paymentId)
    {
        if ($paymentId === '') {
            return 0;
        }
        $conn = $this->resource->getConnection();
        $table = $this->resource->getTableName('oura_payment');
        $select = $conn->select()->from($table, 'order_id')->where('payment_id = ?', $paymentId);
        return (int) $conn->fetchOne($select);
    }
}
