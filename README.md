# Oura Extensions

Official Oura payment plugins for the major website-builder and e-commerce platforms.

Every plugin here is a thin, secure adapter over the **same** Oura API contract — see
[`INTEGRATION.md`](./INTEGRATION.md). The host-platform glue differs; the payment flow,
the money handling, and the signature verification do not.

## Status

See [`FEASIBILITY.md`](./FEASIBILITY.md) for the full per-platform reality.

| Tier | Platform | Folder | Integration model | Status |
|------|----------|--------|-------------------|--------|
| 1 | Shopify | [`shopify/`](./shopify) | Payments App (offsite) | ✅ built + tested · partner gate |
| 1 | WooCommerce | [`woocommerce/`](./woocommerce) | WP payment gateway | ✅ built, PHP-lint clean |
| 1 | Wix | [`wix/`](./wix) | Payment Provider SPI | ✅ built + tested · partner gate |
| 2 | Squarespace | [`payment-link/`](./payment-link) | hosted pay button | ✅ no gateway API — link |
| 2 | BigCommerce | — | partner-built gateway | 🔶 partner-gated (see FEASIBILITY) |
| 2 | Magento / Adobe Commerce | [`magento/`](./magento) | payment method module | ✅ built, PHP-lint clean |
| 2 | PrestaShop | [`prestashop/`](./prestashop) | payment module | ✅ built, PHP-lint clean |
| 3 | Salla | — | partner payment app | 🔶 partner-gated (see FEASIBILITY) |
| 3 | OpenCart | [`opencart/`](./opencart) | payment extension | ✅ built, PHP-lint clean |
| 3 | CS-Cart | [`cs-cart/`](./cs-cart) | payment add-on | ✅ built, PHP-lint clean |
| 4 | Webflow | [`payment-link/`](./payment-link) | hosted pay button | ✅ no gateway API — link |
| 4 | Ecwid | [`payment-link/`](./payment-link) | external payment | ✅ via link (native adapter TBD) |
| 4 | Hostinger | [`payment-link/`](./payment-link) | hosted pay button | ✅ no gateway API — link |

> **Self-hosted** platforms (WooCommerce, Magento, PrestaShop, OpenCart, CS-Cart) ship as
> drop-in plugins that work the moment a merchant installs them. **Hosted** platforms with a
> real gateway SPI (Shopify, Wix) require Oura to be admitted to that platform's payments-partner
> program before going live. Platforms with **no third-party gateway API** (Squarespace, Webflow,
> Hostinger, Ecwid) are served by the hosted [`payment-link/`](./payment-link) pay button.

## Security baseline (non-negotiable, applies to every plugin)

1. **Never trust the browser.** A buyer returning from checkout is a hint, not proof.
   The order is only marked paid after a signature is verified **server-side**.
2. **Verify every signature** with a constant-time comparison and a timestamp tolerance.
3. **Secret keys stay server-side.** The Oura secret key and webhook secret are never
   shipped to the browser or stored in client code.
4. **Amounts are integer paisa.** Convert host-platform decimal amounts to paisa exactly
   (`Math.round(major * 100)`), and re-check the amount on confirmation.
5. **Idempotent confirmation.** Webhook and browser-return can both fire; marking an order
   paid twice must be a no-op.

## Licence

MIT (see `LICENSE`), except the WooCommerce plugin, which is GPL-2.0-or-later as WordPress.org requires
(see `woocommerce/ourapayment-for-woocommerce/LICENSE`).

Report a security problem to security@ourapayment.com instead of opening a public issue.
