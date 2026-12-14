# OuraPayment for WooCommerce

A drop-in WooCommerce payment gateway. **Self-hosted — no approval gate**; it works the moment
a merchant installs and configures it. Implements the [shared Oura contract](../INTEGRATION.md).

## Install

1. Copy `ourapayment-for-woocommerce/` into `wp-content/plugins/`.
2. **Plugins → Activate** "OuraPayment for WooCommerce".
3. **WooCommerce → Settings → Payments → OuraPayment → Manage**, then fill:
   - **API base URL** — leave the default `https://api.ourapayment.com`
   - **Secret API key** — Oura secret key (test or live)
   - **Webhook secret** — Oura Dashboard → Webhooks
   - **Methods** — `esewa,khalti,fonepay`
4. In the **Oura Dashboard**, set the webhook endpoint to:
   `https://your-store.com/?wc-api=oura_webhook`

Oura only appears at checkout when the store currency is **NPR**.

## Flow

```
Checkout → process_payment() creates an Oura payment → redirect to checkout_url
Buyer pays at Oura
  → webhook  /?wc-api=oura_webhook   (authoritative)  ─┐
  → return   /?wc-api=oura_return    (browser)        ─┴→ verify HMAC → payment_complete()
```

The webhook is authoritative; the browser return is the UX path. `finalize_order()` checks
`is_paid()`, so the order is completed exactly once even when both fire.

## Files

| File | Role |
|------|------|
| `oura-payments-for-woocommerce.php` | Plugin header, HPOS declaration, gateway registration |
| `includes/class-oura-api.php` | Oura API client + webhook/return HMAC verification |
| `includes/class-oura-gateway.php` | `WC_Payment_Gateway` — settings, `process_payment`, callbacks |

## Notes

- Amounts convert to integer paisa: `round(total * 100)`. NPR only.
- One Oura payment intent per order (stable idempotency key). After the 30-min intent expiry,
  the buyer should start a fresh order — standard WooCommerce retry behavior.
- HPOS (custom order tables) compatible.

## Store listing (WordPress.org)

`ourapayment-for-woocommerce/readme.txt` is the listing. Checked on 13 Dec 2026 in WordPress 7.2 with
WooCommerce 11.3.2 (block Checkout): order → payment page, signed webhook → paid, a reused return link
for another order → refused, wrong amount → on hold, retry after the cart changes → new payment.
Plugin Check: no errors (two "slow meta query" warnings for the order lookup by payment ID).
Tests without WordPress: `php woocommerce/tests/return-and-webhook.test.php`.
