# Oura Payments for WooCommerce

A drop-in WooCommerce payment gateway. **Self-hosted — no approval gate**; it works the moment
a merchant installs and configures it. Implements the [shared Oura contract](../INTEGRATION.md).

## Install

1. Copy `oura-payments-for-woocommerce/` into `wp-content/plugins/`.
2. **Plugins → Activate** "Oura Payments for WooCommerce".
3. **WooCommerce → Settings → Payments → Oura → Manage**, then fill:
   - **API base URL** — e.g. `https://api.oura.example`
   - **Secret API key** — Oura secret key (test or live)
   - **Webhook secret** — Oura Dashboard → Webhooks
   - **Methods** — `esewa,khalti,ime,connectips,fonepay`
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
