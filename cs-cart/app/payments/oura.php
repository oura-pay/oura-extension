<?php
/**
 * Oura payment processor for CS-Cart.
 * Runs when an order is placed with the Oura payment method. Creates the Oura payment
 * and redirects the buyer to the hosted checkout.
 *
 * In scope (provided by CS-Cart): $order_info, $processor_data, $mode.
 */
use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

$params = $processor_data['processor_params'];
$methods = array_filter(array_map('trim', explode(',', !empty($params['methods']) ? $params['methods'] : 'esewa,khalti,ime,connectips,fonepay')));

$return_url = fn_url('oura.callback?order_id=' . $order_info['order_id'], 'C', 'https');

try {
    $payment = fn_oura_create_payment($params, array(
        'amount' => (int) round($order_info['total'] * 100), // NPR paisa
        'methods' => array_values($methods),
        'reference' => (string) $order_info['order_id'],
        'description' => 'Order ' . $order_info['order_id'],
        'return_url' => $return_url,
        '_idempotency_key' => 'cscart_' . $order_info['order_id'],
    ));
} catch (Exception $e) {
    $pp_response = array(
        'order_status' => 'F',
        'reason_text' => $e->getMessage(),
    );
    fn_finish_payment($order_info['order_id'], $pp_response);
    fn_order_placement_routines('route', $order_info['order_id']);
    exit;
}

db_query('REPLACE INTO ?:oura_payments ?e', array(
    'payment_id' => $payment['id'],
    'order_id' => (int) $order_info['order_id'],
));

header('Location: ' . $payment['checkout_url']);
exit;
