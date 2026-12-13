<?php
/**
 * Plain-PHP checks for the WooCommerce gateway's return and webhook handlers, with WooCommerce
 * stubbed out. Run: php woocommerce/tests/return-and-webhook.test.php  (exit code 0 = all pass)
 */

define('ABSPATH', __DIR__);

final class Halt extends Exception {}

$GLOBALS['orders'] = [];

class WC_Payment_Gateway {
    public $id; public $method_title; public $method_description; public $has_fields; public $supports;
    public $enabled; public $title; public $description; public $form_fields = [];
    public function init_settings() {}
    public function get_option($k, $d = '') {
        $o = ['api_base' => 'https://api.ourapayment.com', 'secret_key' => 'sk_test_x', 'webhook_secret' => 'whsec_test', 'enabled' => 'yes'];
        return isset($o[$k]) ? $o[$k] : $d;
    }
    public function get_return_url($order) { return 'https://shop.example/thanks/' . $order->get_id(); }
}

class WC_Order {
    private $id; private $total; private $meta = []; public $paid = false; public $status = 'pending'; public $notes = [];
    public function __construct($id, $total, $payment_id) { $this->id = $id; $this->total = $total; $this->meta['_oura_payment_id'] = $payment_id; }
    public function get_id() { return $this->id; }
    public function get_total() { return $this->total; }
    public function get_meta($k) { return isset($this->meta[$k]) ? $this->meta[$k] : ''; }
    public function is_paid() { return $this->paid; }
    public function payment_complete($tx = '') { $this->paid = true; $this->status = 'processing'; }
    public function update_status($s, $note = '') { $this->status = $s; $this->notes[] = $note; }
    public function add_order_note($n) { $this->notes[] = $n; }
}

function add_action() {}
function wp_unslash($v) { return $v; }
function __($s) { return $s; }
function esc_html__($s) { return $s; }
function sanitize_text_field($s) { return trim($s); }
function absint($v) { return abs((int) $v); }
function wp_die($msg) { throw new Halt('die: ' . $msg); }
function wp_safe_redirect($url) { throw new Halt('redirect: ' . $url); } // the handler exits right after
function wc_add_notice() {}
function wc_get_checkout_url() { return 'https://shop.example/checkout'; }
function status_header($c) { $GLOBALS['status'] = $c; }
function wc_get_order($id) { return isset($GLOBALS['orders'][$id]) ? $GLOBALS['orders'][$id] : false; }
function wc_get_orders($args) {
    foreach ($GLOBALS['orders'] as $o) {
        if ($o->get_meta($args['meta_key']) === $args['meta_value']) return [$o];
    }
    return [];
}

require __DIR__ . '/../ourapayment-for-woocommerce/includes/class-oura-api.php';
require __DIR__ . '/../ourapayment-for-woocommerce/includes/class-oura-gateway.php';

function signed_return(array $p): array {
    $p['timestamp'] = (string) time();
    $canonical = implode('|', [$p['payment_id'], $p['status'], $p['amount'], $p['currency'], $p['method'], $p['reference'], $p['timestamp']]);
    $p['signature'] = hash_hmac('sha256', $canonical, 'whsec_test');
    return $p;
}

function run_return(array $q) {
    $_GET = $q;
    try { (new Oura_Gateway())->handle_return(); } catch (Halt $e) { return $e->getMessage(); }
    return 'no response';
}

$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }

// Order 1 costs Rs 10 and was paid with pay_cheap. Order 2 costs Rs 50,000 and is unpaid.
$GLOBALS['orders'] = [1 => new WC_Order(1, '10.00', 'pay_cheap'), 2 => new WC_Order(2, '50000.00', 'pay_big')];
$cheap = signed_return(['payment_id' => 'pay_cheap', 'status' => 'succeeded', 'amount' => '1000', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '1']);

// The attack: reuse the signed return of the cheap payment, with the expensive order's ID added.
$out = run_return($cheap + ['order_id' => '2']);
check('a signed return for one order cannot mark another order paid', !$GLOBALS['orders'][2]->paid);
check('the signed payment ID decides the order (order 1 is the one paid)', $GLOBALS['orders'][1]->paid && $out === 'redirect: https://shop.example/thanks/1');

// A signed success whose amount differs from the order total is held, not paid.
$GLOBALS['orders'][3] = new WC_Order(3, '500.00', 'pay_short');
run_return(signed_return(['payment_id' => 'pay_short', 'status' => 'succeeded', 'amount' => '100', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '3']));
check('an amount that does not match the order total is put on hold', !$GLOBALS['orders'][3]->paid && $GLOBALS['orders'][3]->status === 'on-hold');

// Tampering with any signed field breaks the signature.
$GLOBALS['orders'][4] = new WC_Order(4, '20.00', 'pay_four');
$t = signed_return(['payment_id' => 'pay_four', 'status' => 'failed', 'amount' => '2000', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '4']);
$t['status'] = 'succeeded';
check('a tampered status is rejected', strpos(run_return($t), 'die: Invalid OuraPayment signature') === 0 && !$GLOBALS['orders'][4]->paid);

// A non-string signature is a clean rejection, not a fatal error.
$t = signed_return(['payment_id' => 'pay_four', 'status' => 'succeeded', 'amount' => '2000', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '4']);
$t['signature'] = ['x'];
$r = null; try { $r = run_return($t); } catch (Throwable $e) { $r = 'fatal: ' . get_class($e); }
check('an array signature is rejected cleanly', strpos((string) $r, 'die: Invalid OuraPayment signature') === 0);

// Webhooks: during a secret rotation Oura sends one v1 per secret; any match is valid.
$api = new Oura_API('https://api.ourapayment.com', 'sk_test_x', 'whsec_test');
$body = '{"type":"payment.succeeded"}';
$ts = time();
$good = hash_hmac('sha256', $ts . '.' . $body, 'whsec_test');
check('webhook: single v1 verifies', $api->verify_webhook($body, "t=$ts,v1=$good"));
check('webhook: good v1 first, then another v1, verifies', $api->verify_webhook($body, "t=$ts,v1=$good,v1=" . str_repeat('0', 64)));
check('webhook: another v1 first, then the good one, verifies', $api->verify_webhook($body, "t=$ts,v1=" . str_repeat('0', 64) . ",v1=$good"));
check('webhook: no matching v1 is rejected', !$api->verify_webhook($body, "t=$ts,v1=" . str_repeat('0', 64)));
check('webhook: old timestamp is rejected', !$api->verify_webhook($body, 't=' . ($ts - 1000) . ',v1=' . hash_hmac('sha256', ($ts - 1000) . '.' . $body, 'whsec_test')));

echo $failures === 0 ? "\nall passed\n" : "\n$failures failed\n";
exit($failures === 0 ? 0 : 1);
