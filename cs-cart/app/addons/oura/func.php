<?php
/**
 * Oura helpers for CS-Cart: payment-method params + signature verification.
 * Verification mirrors oura-backend/src/lib/signing.ts and returnSignature.ts.
 */
if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

function fn_oura_get_params($payment_id)
{
    $data = fn_get_payment_method_data($payment_id);
    return !empty($data['processor_params']) ? $data['processor_params'] : array();
}

/** Treat any non-open/non-incomplete status as already paid (idempotency guard). */
function fn_oura_order_is_paid($order_info)
{
    return !in_array($order_info['status'], array('N', 'O', 'I'), true);
}

/** A payment pays an order only for its exact total (in paisa). */
function fn_oura_amount_matches($order_info, $amount)
{
    return (int) $amount === (int) round($order_info['total'] * 100);
}

function fn_oura_verify_webhook($raw_body, $header, $secret, $tolerance = 300)
{
    if ($header === '') {
        return false;
    }
    // While Oura rotates its signing secret the header carries one v1 per secret: any match is valid.
    $t = 0;
    $v1 = array();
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
    $expected = hash_hmac('sha256', $t . '.' . $raw_body, $secret);
    foreach ($v1 as $sig) {
        if (hash_equals($expected, $sig)) {
            return true;
        }
    }
    return false;
}

function fn_oura_verify_return($q, $secret, $tolerance = 600)
{
    foreach (array('payment_id', 'status', 'amount', 'currency', 'method', 'reference', 'timestamp', 'signature') as $k) {
        if (isset($q[$k]) && !is_string($q[$k])) {
            return false; // e.g. ?status[]=… — never a valid return
        }
    }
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
    $expected = hash_hmac('sha256', $canonical, $secret);
    return hash_equals($expected, isset($q['signature']) ? $q['signature'] : '');
}

/** Create an Oura payment; returns decoded body or throws. */
function fn_oura_create_payment($params, $body)
{
    $base = rtrim($params['api_base'], '/');
    $ch = curl_init($base . '/v1/payments');
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer ' . $params['secret_key'],
            'Content-Type: application/json',
            'Idempotency-Key: ' . $body['_idempotency_key'],
        ),
        CURLOPT_POSTFIELDS => json_encode(array(
            'amount' => $body['amount'],
            'currency' => 'NPR',
            'methods' => $body['methods'],
            'reference' => $body['reference'],
            'return_url' => $body['return_url'],
            'description' => $body['description'],
        )),
    ));
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if (PHP_VERSION_ID < 80000) {
        curl_close($ch); // a no-op since PHP 8, deprecated in 8.5
    }
    $json = json_decode($raw, true);
    if ($code !== 201 || !is_array($json) || empty($json['checkout_url'])) {
        throw new Exception('Oura create payment failed (' . $code . ')');
    }
    return $json;
}
