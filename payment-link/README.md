# Oura Payment Link / Pay Button

A tiny hosted service that turns any **link or button** into an Oura checkout. Built for
platforms that do **not** allow third-party payment gateways (Squarespace, Webflow, Hostinger
Website Builder) and as a universal fallback. Implements the
[shared Oura contract](../INTEGRATION.md).

See [`../FEASIBILITY.md`](../FEASIBILITY.md) for why these platforms need this approach.

## How it works

```
Generate a signed link  →  buyer clicks button  →  /pay verifies signature → opens Oura payment
   → redirect to Oura checkout → buyer pays → /return verifies Oura signature
   → bounce to your thank-you URL with ?oura_status=succeeded&oura_payment_id=...
```

The amount and destination are **HMAC-signed into the link**, so a buyer can't edit the amount
in the URL. The merchant generates links server-side with the CLI.

## Generate a pay link

```bash
npm install
npm run make-link -- 100000 https://your-site.com/thank-you NPR
# → https://pay.oura.example/pay?amount=100000&currency=NPR&redirect=...&sig=...
```

`100000` = paisa (NPR 1000.00). Put that URL behind any "Buy"/"Pay" button.

## Run

```bash
npm run build && npm start   # or npm run dev
npm test                     # link-signing + Oura return tests
```

## Embedding examples

- **Squarespace**: Button block → link to the generated URL.
- **Webflow**: Link block / button → external URL.
- **Hostinger Website Builder**: Button → link.
- **Plain HTML / anywhere**: `<a class="btn" href="PAY_LINK">Pay with Oura</a>`

## Notes

- For order-level reconciliation, also configure an Oura **webhook** to your own backend; the
  redirect is the buyer-facing confirmation, the webhook is authoritative.
- One Oura account (env credentials). For multi-merchant SaaS, store per-merchant creds and key
  links by merchant.
