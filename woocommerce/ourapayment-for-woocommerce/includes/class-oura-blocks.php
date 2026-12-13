<?php
if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Shows the gateway in the block-based Checkout (the default checkout since WooCommerce 8.3). */
final class Oura_Blocks_Support extends AbstractPaymentMethodType {

    protected $name = 'oura';

    public function initialize() {
        $this->settings = get_option('woocommerce_oura_settings', []);
    }

    public function is_active() {
        return 'yes' === $this->get_setting('enabled');
    }

    public function get_payment_method_script_handles() {
        wp_register_script(
            'ourapayment-blocks',
            plugins_url('assets/js/blocks.js', OURAPAYMENT_WC_FILE),
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            OURAPAYMENT_WC_VERSION,
            true
        );
        return ['ourapayment-blocks'];
    }

    public function get_payment_method_data() {
        return [
            'title'       => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'supports'    => ['products'],
        ];
    }
}
