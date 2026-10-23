# Oura payment extension for OpenCart 3.x

Self-hosted OpenCart payment extension. **No approval gate.** Implements the
[shared Oura contract](../INTEGRATION.md).

## Install

1. Copy the contents of `upload/` into your OpenCart root (merges into `catalog/` and `admin/`).
2. **Extensions → Installer** is not needed (no `install.xml`); instead go to
   **Extensions → Extensions → Payments → Oura → Install (+)**, then **Edit**.
3. Set API base URL, secret key, webhook secret, methods, success order status, enable.
4. In the **Oura Dashboard**, set the webhook endpoint to the value shown in the settings
   screen: `https://your-store.com/index.php?route=extension/payment/oura/webhook`.

Oura is offered only for **NPR** orders.

## Flow

```
Confirm page → "Confirm Payment" → confirm() creates an Oura payment → JS redirects to checkout_url
Buyer pays
  → webhook  route=extension/payment/oura/webhook   (authoritative)  ─┐
  → callback route=extension/payment/oura/callback   (browser)        ─┴→ verify HMAC → addOrderHistory()
```

`finalize()` only acts while the order is still unconfirmed (`order_status_id == 0`), so the
webhook and browser callback can't both confirm it.

## Files (under `upload/`)

| Path | Role |
|------|------|
| `catalog/controller/extension/payment/oura.php` | confirm / callback / webhook + Oura API & HMAC |
| `catalog/view/theme/default/template/extension/payment/oura.twig` | checkout button |
| `admin/controller/extension/payment/oura.php` | settings + creates `oura_payment` table |
| `admin/view/template/extension/payment/oura.twig` | settings form |
| `*/language/en-gb/extension/payment/oura.php` | language strings |

Maps `payment_id → order_id` in table `oura_payment`.
