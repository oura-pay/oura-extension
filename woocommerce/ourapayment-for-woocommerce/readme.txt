=== OuraPayment for WooCommerce ===
Contributors: ourapayment
Tags: esewa, khalti, fonepay, nepal, payment gateway
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take eSewa, Khalti and Fonepay payments in your WooCommerce store with one integration.

== Description ==

OuraPayment adds one payment method to your checkout. Your customer picks eSewa, Khalti or Fonepay on a hosted payment page and pays there. Through Khalti they can also pay with connectIPS, mobile banking or a card.

* Payments go to your own eSewa, Khalti and Fonepay merchant accounts. OuraPayment does not hold your money.
* Test mode with sandbox wallets, so you can try a full payment before going live.
* The order is marked paid only after a signed confirmation from OuraPayment, and only for the exact order total.
* The checkout shows only the payment methods your account can take right now.

You need an OuraPayment account. Sign up at [ourapayment.com](https://ourapayment.com). Your store currency must be Nepalese rupee (NPR).

The source code is on [GitHub](https://github.com/oura-pay/oura-extension). Contributions are welcome.

== Installation ==

1. In WordPress, go to Plugins, Add New, search for "OuraPayment", then install and activate it. Or upload the `ourapayment-for-woocommerce` folder to `wp-content/plugins/`.
2. Go to WooCommerce, Settings, Payments, and open OuraPayment.
3. Paste your secret API key (`sk_test_…` to test, `sk_live_…` to go live) and your webhook secret from the OuraPayment dashboard.
4. In the OuraPayment dashboard, under Webhooks, set the webhook URL to `https://your-store.example/?wc-api=oura_webhook`.
5. Place a test order to check that everything works, then switch to your live key.

== Frequently Asked Questions ==

= Which currencies are supported? =

Nepalese rupee (NPR) only. The payment method is hidden when your store uses another currency.

= Does OuraPayment hold my money? =

No. Each payment goes to your own merchant account with eSewa, Khalti or Fonepay.

= What happens if the customer closes the browser after paying? =

The order is still marked paid. OuraPayment sends a signed webhook to your store, and that confirmation does not depend on the customer's browser.

= Where can I get help? =

Read the guide at [docs.ourapayment.com](https://docs.ourapayment.com/plugins/woocommerce/) or write to contact@ourapayment.com.

== External services ==

This plugin connects to the OuraPayment API (`https://api.ourapayment.com`) to take payments. It needs this service to work.

* When a customer places an order and picks OuraPayment, the plugin sends the order total, currency, order number, a short order description, the order key and the return address of your store to the API. The API answers with the address of the hosted payment page, and the customer is sent there.
* The customer then pays on the OuraPayment payment page and with the wallet or bank they choose (eSewa, Khalti or Fonepay). Those services have their own terms.
* OuraPayment sends signed payment confirmations (webhooks) to your store. The plugin checks the signature with your webhook secret.

The plugin sends no data before a customer chooses OuraPayment at checkout.

OuraPayment [terms of service](https://ourapayment.com/terms) and [privacy policy](https://ourapayment.com/privacy).

== Changelog ==

= 0.1.0 =
* First release.
