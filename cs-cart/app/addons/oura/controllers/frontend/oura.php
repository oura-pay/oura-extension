<?php
/**
 * Oura callback (browser return) + webhook (authoritative) for CS-Cart.
 * Routes: oura.callback , oura.webhook
 */
use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

if ($mode == 'callback') {
    $q = $_GET;
    // Only signed fields choose the order: the payment ID was stored against the order it was
    // created for. Anything else in the URL (an order ID) could be swapped by the buyer.
    $payment_id = isset($q['payment_id']) && is_string($q['payment_id']) ? $q['payment_id'] : '';
    $order_id = $payment_id === '' ? 0 : (int) db_get_field('SELECT order_id FROM ?:oura_payments WHERE payment_id = ?s', $payment_id);
    $order_info = $order_id ? fn_get_order_info($order_id) : array();

    if (!empty($order_info)) {
        $params = fn_oura_get_params($order_info['payment_id']);
        if (fn_oura_verify_return($q, isset($params['webhook_secret']) ? $params['webhook_secret'] : '')) {
            if ($q['status'] === 'succeeded' && !fn_oura_order_is_paid($order_info)
                && fn_oura_amount_matches($order_info, $q['amount'])) {
                fn_finish_payment($order_id, array('order_status' => 'P', 'reason_text' => 'Oura payment ' . $payment_id));
            }
        }
    }

    fn_order_placement_routines('route', $order_id);
    exit;
}

if ($mode == 'webhook') {
    $raw = file_get_contents('php://input');
    $header = isset($_SERVER['HTTP_X_OURA_SIGNATURE']) ? $_SERVER['HTTP_X_OURA_SIGNATURE'] : '';
    $event = json_decode($raw, true);
    $type = isset($event['type']) ? $event['type'] : '';
    $payment_id = isset($event['data']['payment_id']) ? $event['data']['payment_id'] : (isset($event['id']) ? $event['id'] : '');

    $order_id = (int) db_get_field('SELECT order_id FROM ?:oura_payments WHERE payment_id = ?s', $payment_id);
    if ($order_id) {
        $order_info = fn_get_order_info($order_id);
        $params = fn_oura_get_params($order_info['payment_id']);
        if (fn_oura_verify_webhook($raw, $header, isset($params['webhook_secret']) ? $params['webhook_secret'] : '')) {
            if ($type === 'payment.succeeded' && !fn_oura_order_is_paid($order_info)
                && fn_oura_amount_matches($order_info, isset($event['data']['amount']) ? $event['data']['amount'] : -1)) {
                fn_finish_payment($order_id, array('order_status' => 'P', 'reason_text' => 'Oura payment ' . $payment_id));
            }
            header('HTTP/1.1 200 OK');
            exit('ok');
        }
    }

    header('HTTP/1.1 401 Unauthorized');
    exit;
}

return array(CONTROLLER_STATUS_NO_PAGE);
