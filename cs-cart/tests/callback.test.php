<?php
/**
 * Plain-PHP checks for the CS-Cart add-on's browser-return callback and webhook signature, with
 * CS-Cart stubbed out. Run: php cs-cart/tests/callback.test.php  (exit code 0 = all pass)
 */

namespace Tygh { class Registry {} }

namespace {

define('BOOTSTRAP', true);
define('CONTROLLER_STATUS_NO_PAGE', 404);

final class Halt extends Exception {}

// Orders: 1 costs Rs 10 and was paid with pay_cheap; 2 costs Rs 50,000 (pay_big); 3 costs Rs 500 (pay_short).
$GLOBALS['orders'] = [1 => ['order_id' => 1, 'total' => 10.0, 'status' => 'O', 'payment_id' => 7],
                      2 => ['order_id' => 2, 'total' => 50000.0, 'status' => 'O', 'payment_id' => 7],
                      3 => ['order_id' => 3, 'total' => 500.0, 'status' => 'O', 'payment_id' => 7]];
$GLOBALS['oura_payments'] = ['pay_cheap' => 1, 'pay_big' => 2, 'pay_short' => 3];

function fn_get_order_info($id) { return isset($GLOBALS['orders'][$id]) ? $GLOBALS['orders'][$id] : false; }
function fn_get_payment_method_data($id) { return ['processor_params' => ['webhook_secret' => 'whsec_test']]; }
function db_get_field($sql, $payment_id) { return isset($GLOBALS['oura_payments'][$payment_id]) ? $GLOBALS['oura_payments'][$payment_id] : null; }
function fn_finish_payment($order_id, $resp) { $GLOBALS['orders'][$order_id]['status'] = $resp['order_status']; }
function fn_order_placement_routines($action, $order_id) { throw new Halt('route ' . $order_id); } // the controller exits right after

require __DIR__ . '/../app/addons/oura/func.php';

function signed_return(array $p) {
    $p['timestamp'] = (string) time();
    $canonical = implode('|', [$p['payment_id'], $p['status'], $p['amount'], $p['currency'], $p['method'], $p['reference'], $p['timestamp']]);
    $p['signature'] = hash_hmac('sha256', $canonical, 'whsec_test');
    return $p;
}

function run_callback(array $q) {
    $_GET = $q;
    $mode = 'callback';
    try { require __DIR__ . '/../app/addons/oura/controllers/frontend/oura.php'; } catch (Halt $e) { return $e->getMessage(); }
    return 'no response';
}

$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }

$cheap = signed_return(['payment_id' => 'pay_cheap', 'status' => 'succeeded', 'amount' => '1000', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '1']);

// The attack: reuse the signed return of the cheap payment, with the expensive order's ID added.
$out = run_callback($cheap + ['order_id' => '2']);
check('a signed return for one order cannot mark another order paid', $GLOBALS['orders'][2]['status'] === 'O');
check('the signed payment ID decides the order (order 1 is the one paid)', $GLOBALS['orders'][1]['status'] === 'P' && $out === 'route 1');

run_callback(signed_return(['payment_id' => 'pay_short', 'status' => 'succeeded', 'amount' => '100', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '3']));
check('an amount that does not match the order total does not mark it paid', $GLOBALS['orders'][3]['status'] !== 'P');

$t = signed_return(['payment_id' => 'pay_big', 'status' => 'failed', 'amount' => '5000000', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '2']);
$t['status'] = 'succeeded';
run_callback($t);
check('a tampered status is rejected', $GLOBALS['orders'][2]['status'] === 'O');

$t = signed_return(['payment_id' => 'pay_big', 'status' => 'succeeded', 'amount' => '5000000', 'currency' => 'NPR', 'method' => 'esewa', 'reference' => '2']);
$t['signature'] = ['x'];
$r = null; try { $r = run_callback($t); } catch (Throwable $e) { $r = 'fatal: ' . get_class($e); }
check('an array signature is rejected cleanly', $r === 'route 2' && $GLOBALS['orders'][2]['status'] === 'O');

$body = '{"type":"payment.succeeded"}';
$ts = time();
$good = hash_hmac('sha256', $ts . '.' . $body, 'whsec_test');
$zero = str_repeat('0', 64);
check('webhook: single v1 verifies', fn_oura_verify_webhook($body, "t=$ts,v1=$good", 'whsec_test'));
check('webhook: good v1 first, then another v1, verifies', fn_oura_verify_webhook($body, "t=$ts,v1=$good,v1=$zero", 'whsec_test'));
check('webhook: another v1 first, then the good one, verifies', fn_oura_verify_webhook($body, "t=$ts,v1=$zero,v1=$good", 'whsec_test'));
check('webhook: no matching v1 is rejected', !fn_oura_verify_webhook($body, "t=$ts,v1=$zero", 'whsec_test'));

echo $failures === 0 ? "\nall passed\n" : "\n$failures failed\n";
exit($failures === 0 ? 0 : 1);
}
