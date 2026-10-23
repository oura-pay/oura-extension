# Oura payment module for Magento 2 / Adobe Commerce

Self-hosted Magento 2 offsite redirect payment method. **No approval gate.** Implements the
[shared Oura contract](../INTEGRATION.md).

## Install

```bash
# copy the module to app/code/Oura/Payments, then:
bin/magento module:enable Oura_Payments
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

Configure under **Stores → Configuration → Sales → Payment Methods → Oura**: enable, title,
API base URL, secret key, webhook secret, methods. Secret/webhook values are stored encrypted.

In the **Oura Dashboard**, set the webhook endpoint to:
`https://your-store.com/oura/webhook`

Offered for **NPR** orders only.

## Flow

```
Checkout → Place Order (method "oura", pending_payment) → afterPlaceOrder → oura/standard/redirect
   → creates Oura payment, maps payment_id→order, redirects to checkout_url
Buyer pays
  → oura/webhook            (authoritative)  ─┐
  → oura/standard/response  (browser)        ─┴→ verify HMAC → OrderFinalizer (idempotent)
```

`OrderFinalizer` acts only while the order is `pending_payment`, so webhook + return resolve once.

## Key files (`app/code/Oura/Payments/`)

| File | Role |
|------|------|
| `Model/Oura.php` | Payment method (offsite redirect) |
| `Model/OuraClient.php` | Oura API, HMAC verification, `payment_id→order` map |
| `Model/OrderFinalizer.php` | Idempotent order transition |
| `Controller/Standard/Redirect.php` | Create payment + redirect to Oura |
| `Controller/Standard/Response.php` | Browser return |
| `Controller/Webhook/Index.php` | Authoritative webhook (CSRF-exempt) |
| `etc/db_schema.xml` | `oura_payment` table |
| `view/frontend/...` | Checkout renderer, template, layout |

## ⚠️ Validate on a real instance

This module is structurally complete and PHP-lints clean, but Magento can't be exercised here.
Before production, verify on Magento **2.4.x**:
- `Model/Oura.php` extends the deprecated `AbstractMethod`; on 2.4.7+ confirm it loads or port to
  the Payment Gateway (command pool) pattern.
- Checkout renderer appears and `afterPlaceOrder` redirects correctly.
- Consider creating an invoice on `payment.succeeded` if you want orders auto-invoiced.
