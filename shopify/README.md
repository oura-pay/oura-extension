# Oura Payments App for Shopify

Adds **Oura** (eSewa, Khalti, Fonepay, and connectIPS, mobile banking and cards through Khalti) as a payment method in Shopify
checkout, using Shopify's **Payments App** offsite flow. The shopper is redirected to Oura's
hosted checkout and back; the order is marked paid only after a **server-side signature check**.

This is a connector service (Node + Express). It implements the
[shared Oura integration contract](../INTEGRATION.md).

## ⚠️ Approval gate

A custom gateway cannot just "install" into Shopify checkout. Oura must be admitted to the
**Shopify Payments Partner program** and create a Payments App in the Partner Dashboard. This
code is the connector that program requires — necessary, but it only goes live once the app is
approved and the merchant enables Oura in **Settings → Payments**.

## Payment flow

```
Buyer picks "Oura" → Shopify POSTs payment session to this connector
   → connector verifies Shopify HMAC, creates an Oura payment
   → responds { redirect_url: oura_checkout_url }
Buyer pays at Oura
   → Oura webhook (authoritative)  ─┐
   → Oura return redirect (browser) ─┴→ connector verifies Oura signature
       → paymentSessionResolve / paymentSessionReject (idempotent)
       → redirect buyer to Shopify to finalize the order
```

The webhook is authoritative; the browser return is a UX path. Both verify an HMAC signature
and finalize through one per-payment lock, so the order is resolved exactly once.

## Endpoints

| Method | Path | Purpose |
|--------|------|---------|
| GET  | `/shopify/install` | Start OAuth (`?shop=foo.myshopify.com`) |
| GET  | `/shopify/auth/callback` | OAuth callback → stores access token |
| POST | `/shopify/payments/session` | Shopify payment session URL (offsite) |
| GET  | `/shopify/oura/return` | Buyer returns from Oura checkout |
| POST | `/shopify/oura/webhook` | Oura authoritative confirmation |
| POST | `/shopify/webhooks` | `app/uninstalled` + GDPR webhooks |
| GET  | `/healthz` | Health check |

## Setup

1. **Partner Dashboard** → create the app + a Payments App extension. Set:
   - Payment session URL → `{APP_URL}/shopify/payments/session`
   - App URL / redirect → `{APP_URL}/shopify/auth/callback`
   - Webhooks (`app/uninstalled`, GDPR topics) → `{APP_URL}/shopify/webhooks`
2. **Oura Dashboard** → create a secret API key and a webhook endpoint pointing at
   `{APP_URL}/shopify/oura/webhook`; copy the webhook secret.
3. Copy `.env.example` → `.env` and fill every value
   (`ENCRYPTION_KEY` via `openssl rand -base64 32`).
4. Install and run:

```bash
npm install
npm run build && npm start   # or: npm run dev
npm test                     # signature-verification tests
```

## Production notes

- **Storage**: the default encrypted-file store (`src/lib/store.ts`, AES-256-GCM at rest) is a
  single-process MVP. Swap it for Postgres behind the same interface before scaling out.
- **Multi-merchant**: Oura credentials currently come from env (one connected Oura account). For
  a public multi-merchant app, capture each shop's Oura key/secret during onboarding and store
  them per shop — `store.ts` is the extension point.
- **API version**: pinned by `SHOPIFY_API_VERSION`. Confirm the Payments Apps API mutation
  fields against the current version before going live.
- **Refunds/captures**: this MVP runs `sale` (auto-capture). Refund/capture/void session
  callbacks are not yet wired (Oura has no refund API exposed) — handle refunds manually for now.
