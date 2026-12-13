<?php
/**
 * Plugin Name:          OuraPayment for WooCommerce
 * Plugin URI:           https://docs.ourapayment.com/plugins/woocommerce/
 * Description:          Accept eSewa, Khalti and Fonepay, plus connectIPS, mobile banking and cards through Khalti, with one integration.
 * Version:              0.1.0
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               OuraPayment
 * Author URI:           https://ourapayment.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ourapayment-for-woocommerce
 * WC requires at least: 6.0
 *
 * Implements the shared Oura integration contract (see oura-extension/INTEGRATION.md).
 */

if (!defined('ABSPATH')) {
    exit;
}

define('OURAPAYMENT_WC_FILE', __FILE__);
define('OURAPAYMENT_WC_VERSION', '0.1.0');

// Declare High-Performance Order Storage (HPOS) and block Checkout compatibility.
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
    if (!class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class)) {
        return;
    }
    require_once __DIR__ . '/includes/class-oura-blocks.php';
    $registry->register(new Oura_Blocks_Support());
});

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }
    require_once __DIR__ . '/includes/class-oura-api.php';
    require_once __DIR__ . '/includes/class-oura-gateway.php';

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'Oura_Gateway';
        return $gateways;
    });
});
