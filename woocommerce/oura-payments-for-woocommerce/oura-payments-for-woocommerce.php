<?php
/**
 * Plugin Name: Oura Payments for WooCommerce
 * Description: Accept eSewa, Khalti and Fonepay, plus connectIPS, mobile banking and cards through Khalti, via Oura — Nepal's unified payment gateway.
 * Version:     0.1.0
 * Author:      Oura
 * License:     GPL-2.0-or-later
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 *
 * Implements the shared Oura integration contract (see oura-extension/INTEGRATION.md).
 */

if (!defined('ABSPATH')) {
    exit;
}

// Declare High-Performance Order Storage (HPOS) compatibility.
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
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
