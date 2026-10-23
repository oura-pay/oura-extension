# Platform feasibility — what can actually integrate Oura

Not every platform lets a third party add a checkout payment gateway. This is the honest map,
so effort goes where it produces working integrations.

## ✅ Self-hosted — drop-in plugin works immediately (no approval)

| Platform | Folder | Status |
|----------|--------|--------|
| WooCommerce | `woocommerce/` | Built, PHP-lint clean, HMAC cross-checked |
| PrestaShop | `prestashop/` | Built, PHP-lint clean |
| OpenCart | `opencart/` | Built, PHP-lint clean |
| Magento 2 | `magento/` | Built, PHP-lint clean (validate on a 2.4.x instance) |
| CS-Cart | `cs-cart/` | Built, PHP-lint clean (validate on a 4.x instance) |

## 🔶 Hosted with a real (partner-gated) gateway/payment SPI

These expose a true checkout-gateway integration, but only after Oura is admitted to the
platform's payments-partner program.

| Platform | Folder | Mechanism | Status |
|----------|--------|-----------|--------|
| Shopify | `shopify/` | Payments App (offsite) | Built + tested; needs Partner approval |
| Wix | `wix/` | Payment Provider SPI | Built + tested; needs Dev Center onboarding |
| Salla | — | Salla Partner "payment app" | Partner-gated; schema not public without a partner account. Use the **payment-link** as interim. |

## ⛔ No open third-party checkout gateway

These platforms restrict checkout to their own/named processors. A custom gateway cannot be
installed by a third party, regardless of code. The realistic Oura integration is the hosted
**payment link / pay button** (`payment-link/`), or — where available — an external-payment app.

| Platform | Why blocked | Oura path |
|----------|-------------|-----------|
| Squarespace | Checkout limited to Stripe/PayPal/Square/Apple Pay; no gateway API | `payment-link/` button |
| Webflow Ecommerce | Checkout limited to Stripe/PayPal/Apple Pay | `payment-link/` button |
| Hostinger Website Builder | Built-in/limited processors only | `payment-link/` button |
| BigCommerce | No self-serve custom-gateway API; payment gateways are partner-built into the platform | Partner program, or `payment-link/` button |
| Ecwid | Has a "custom payment" app model (external payment URL) | `payment-link/` button today; a native Ecwid external-payment adapter can be added once the app's payload encryption is confirmed against current Ecwid docs |

## Summary

- **8 platforms** have working code here (5 self-hosted + Shopify + Wix + the universal link).
- **Salla / BigCommerce** are partner-gated — code can follow once Oura holds partner access and
  the exact API schema is available (no guessing on payment APIs).
- **Squarespace / Webflow / Hostinger / Ecwid** are served today by the hosted payment link.
