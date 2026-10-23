# Oura Payment Provider for Wix

A connector that adds **Oura** as a payment provider on Wix stores, via the Wix
**Payment Service Provider (PSP) SPI**. Multi-merchant: each Wix merchant supplies their own
Oura credentials. Implements the [shared Oura contract](../INTEGRATION.md).

## ⚠️ Approval gate

Wix custom payment providers require onboarding through the **Wix Dev Center** (Payment Provider
app). This connector is the service Wix calls; it goes live once the app is approved and the
merchant connects Oura from their dashboard.

## SPI endpoints (set these as your service URLs in the Dev Center)

| Wix SPI | Path |
|---------|------|
| Connect Account | `POST /wix/connect-account` |
| Create Transaction | `POST /wix/create-transaction` |
| Refund Transaction | `POST /wix/refund-transaction` |
| Oura return (browser) | `GET /wix/return` |
| Oura webhook (authoritative) | `POST /wix/oura-webhook` |

Merchant credentials configured in the Dev Center must be: `api_base`, `secret_key`,
`webhook_secret` (the merchant's Oura values).

## Flow

```
Buyer pays → createTransaction → connector opens an Oura payment → returns { pluginTransactionId, redirectUrl }
Buyer pays at Oura
  → /wix/oura-webhook (authoritative)  ─┐
  → /wix/return (browser)              ─┴→ verify Oura HMAC → submitEvent(approved|declined) to Wix
```

`amount` from Wix (`order.description.totalAmount`) is already in **minor units** (paisa) — no
conversion. Every Wix request is verified via the signed `Digest: JWT=...` header against your
app's Wix public key (fails closed if `WIX_PUBLIC_KEY` is unset).

## Run

```bash
npm install
npm run build && npm start   # or npm run dev
npm test                     # Oura signature tests
```

## ⚠️ Validate against current Wix docs

- The **Submit Event** outbound call (`src/lib/wix.ts`) endpoint + auth scheme must be confirmed
  for your app in the Dev Center — the event semantics (approved/declined + the two transaction
  ids) are stable, the transport may differ.
- Confirm the `Digest` JWT body-digest claim name; the connector binds to it when present and
  otherwise accepts a validly-signed token.
- Refunds report "manual" (`reasonCode` 3013) until Oura exposes a refund API.
