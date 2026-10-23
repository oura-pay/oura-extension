# Oura payment module for PrestaShop (1.7 / 8)

Self-hosted PrestaShop payment module. **No approval gate.** Implements the
[shared Oura contract](../INTEGRATION.md).

## Install

1. Zip the `oura/` folder and upload via **Modules → Module Manager → Upload a module**
   (or copy `oura/` into `modules/`).
2. Install, then **Configure** and set API base URL, secret key, webhook secret, methods.
3. In the **Oura Dashboard**, set the webhook endpoint to the `webhook` controller URL —
   open it from the module link, format:
   `https://your-store.com/index.php?fc=module&module=oura&controller=webhook`
   (or the friendly-URL equivalent).

Oura is offered only for **NPR** carts when configured.

## Flow

```
Checkout → "Pay with Oura" → redirect controller creates an Oura payment → checkout_url
Buyer pays
  → webhook controller   (authoritative)  ─┐
  → return controller    (browser)        ─┴→ verify HMAC → finalize() → validateOrder()
```

`finalize()` records the created `id_order` and guards with `Order::getOrderByCartId()`, so the
order is created exactly once even when webhook and return race.

## Files

| File | Role |
|------|------|
| `oura/oura.php` | `PaymentModule` — install, settings, `hookPaymentOptions`, `finalize()` |
| `oura/classes/OuraApi.php` | Oura API client + HMAC verification (cURL) |
| `oura/controllers/front/redirect.php` | Creates payment, redirects to Oura |
| `oura/controllers/front/return.php` | Browser return → finalize → order confirmation |
| `oura/controllers/front/webhook.php` | Authoritative confirmation |

Maps `payment_id → id_cart/secure_key/id_order` in table `oura_payment`.
