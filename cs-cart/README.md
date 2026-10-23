# Oura payment add-on for CS-Cart (4.x)

Self-hosted CS-Cart payment add-on. **No approval gate.** Implements the
[shared Oura contract](../INTEGRATION.md).

## Install

1. Copy the folders under this directory into your CS-Cart root (they merge into
   `app/`, `design/`, `var/`).
2. **Administration → Add-ons**, find **Oura Payments**, click **Install**
   (this creates the `oura_payments` table).
3. **Administration → Payment methods → Add payment method**, choose processor **Oura**, then
   fill API base URL, secret key, webhook secret, methods.
4. In the **Oura Dashboard**, set the webhook endpoint to:
   `https://your-store.com/index.php?dispatch=oura.webhook`

NPR stores only.

## Flow

```
Place order (Oura) → app/payments/oura.php creates an Oura payment → redirect to checkout_url
Buyer pays
  → dispatch=oura.webhook   (authoritative)  ─┐
  → dispatch=oura.callback  (browser)        ─┴→ verify HMAC → fn_finish_payment(status 'P')
```

Both paths guard with `fn_oura_order_is_paid()`, so the order is settled once.

## Files

| Path | Role |
|------|------|
| `app/addons/oura/addon.xml` | Add-on manifest + `oura_payments` table |
| `app/addons/oura/func.php` | HMAC verification, Oura API, helpers |
| `app/payments/oura.php` | Payment processor (creates payment, redirects) |
| `app/addons/oura/controllers/frontend/oura.php` | `callback` + `webhook` |
| `design/.../payments/oura.tpl` | Payment-method settings form |

## ⚠️ Validate on a real CS-Cart install

Structurally complete and PHP-lints clean, but CS-Cart's runtime (payment-processor include
contract, `fn_finish_payment` status codes) can't be exercised here — verify on CS-Cart 4.x.
