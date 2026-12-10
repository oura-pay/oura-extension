# Oura Integration Contract

Single source of truth for every plugin in this folder. Verified against `oura-backend`.

All amounts are **integer paisa** (NPR × 100). Currency is `NPR`.

## 1. Create a payment (server-to-server)

```
POST {OURA_API_BASE}/v1/payments
Authorization: Bearer <secret_api_key>
Idempotency-Key: <unique per attempt>
Content-Type: application/json

{
  "amount": 100000,                  // paisa (= NPR 1000.00)
  "currency": "NPR",
  "methods": ["esewa","khalti","fonepay"],
  "reference": "order-1234",         // your order id (<=128 chars)
  "description": "Order #1234",       // optional (<=500 chars)
  "return_url": "https://connector.example/return",  // where the BROWSER comes back
  "metadata": { "anything": "you need on confirmation" }
}
```

`methods` takes the rails only: `esewa`, `khalti` and `fonepay`. Khalti's page also offers connectIPS,
mobile banking and cards, so there is no separate value for them. Only list rails the merchant has live
(their own keys, or Khalti through Oura); other values are rejected with a 400.

Response `201`:

```json
{
  "id": "pay_...",
  "object": "payment",
  "amount": 100000,
  "currency": "NPR",
  "status": "created",
  "methods": ["esewa","khalti"],
  "checkout_url": "https://checkout.example/?paymentId=pay_...&clientSecret=...",
  "client_secret": "cs_...",
  "expires_at": "2026-06-26T12:30:00.000Z",
  "created_at": "2026-06-26T12:00:00.000Z"
}
```

- `Idempotency-Key` is **required**. Reuse the same key to safely retry one logical attempt.
- Redirect the shopper's browser to `checkout_url`.

## 2. Confirm the payment

Two independent confirmations arrive, both signed with the merchant's **webhook secret**
(set in the Oura dashboard). **Treat the webhook as authoritative; the return is a UX hint.**
Both must be verified server-side and handled idempotently.

### 2a. Webhook (authoritative, server-to-server)

```
POST <your configured webhook url>
X-Oura-Signature: t=<unix_seconds>,v1=<hex>
Content-Type: application/json

{
  "id": "pay_...",
  "type": "payment.succeeded",        // or payment.failed | payment.expired
  "data": { "payment_id": "pay_...", "amount": 100000, "currency": "NPR",
            "method": "khalti", "status": "succeeded" },
  "created_at": "2026-06-26T12:05:00.000Z"
}
```

Verify: `v1 == HMAC_SHA256( secret, "<t>.<raw_request_body>" )` as hex, and
`abs(now - t) <= 300s`. Constant-time compare.

### 2b. Return URL (browser redirect back)

Oura appends signed query params to your `return_url`:

```
payment_id, status, amount, currency, method, reference, timestamp, signature
```

Verify: `signature == HMAC_SHA256( secret, canonical )` as hex, where

```
canonical = payment_id|status|amount|currency|method|reference|timestamp
```

`method` and `reference` use the empty string when absent. Tolerance `600s`.
`status` ∈ `succeeded | failed | processing | expired | cancelled`.

> The webhook signature (2a) signs `"{t}.{body}"`; the return signature (2b) signs the
> pipe-joined canonical string. They are different — do not mix them up.

### 2c. Fetch / re-verify (optional but recommended)

```
GET {OURA_API_BASE}/v1/payments/{id}
Authorization: Bearer <secret_api_key>
```

Use this as the ground-truth check before fulfilling, instead of trusting the payload amount.

## 3. Reference HMAC implementations

### Node.js (mirrors `oura-backend/src/lib/signing.ts` + `returnSignature.ts`)

```js
import { createHmac, timingSafeEqual } from 'crypto';

const eqHex = (a, b) => {
  try { const x = Buffer.from(a, 'hex'), y = Buffer.from(b, 'hex');
        return x.length === y.length && timingSafeEqual(x, y); } catch { return false; }
};

export function verifyWebhook(rawBody, header, secret, tol = 300) {
  const p = Object.fromEntries(header.split(',').map(s => s.split('=')));
  const t = parseInt(p.t, 10);
  if (!t || Math.abs(Date.now() / 1000 - t) > tol) return false;
  const expected = createHmac('sha256', secret).update(`${t}.${rawBody}`).digest('hex');
  return eqHex(p.v1 || '', expected);
}

export function verifyReturn(q, secret, tol = 600) {
  const t = parseInt(q.timestamp, 10);
  if (!t || Math.abs(Date.now() / 1000 - t) > tol) return false;
  const canonical = [q.payment_id, q.status, q.amount, q.currency,
                     q.method || '', q.reference || '', q.timestamp].join('|');
  const expected = createHmac('sha256', secret).update(canonical).digest('hex');
  return eqHex(q.signature || '', expected);
}
```

### PHP (for WooCommerce / Magento / PrestaShop / OpenCart)

```php
function oura_verify_webhook(string $rawBody, string $header, string $secret, int $tol = 300): bool {
    $p = [];
    foreach (explode(',', $header) as $kv) { [$k, $v] = array_pad(explode('=', $kv, 2), 2, ''); $p[$k] = $v; }
    $t = (int)($p['t'] ?? 0);
    if (!$t || abs(time() - $t) > $tol) return false;
    $expected = hash_hmac('sha256', $t . '.' . $rawBody, $secret);
    return hash_equals($expected, $p['v1'] ?? '');
}

function oura_verify_return(array $q, string $secret, int $tol = 600): bool {
    $t = (int)($q['timestamp'] ?? 0);
    if (!$t || abs(time() - $t) > $tol) return false;
    $canonical = implode('|', [
        $q['payment_id'] ?? '', $q['status'] ?? '', $q['amount'] ?? '', $q['currency'] ?? '',
        $q['method'] ?? '', $q['reference'] ?? '', $q['timestamp'] ?? '',
    ]);
    return hash_equals(hash_hmac('sha256', $canonical, $secret), $q['signature'] ?? '');
}
```

## 4. Status mapping

| Oura status | Fulfil order? |
|-------------|---------------|
| `succeeded` | yes — mark paid |
| `failed` / `expired` / `cancelled` | no — fail the order |
| `processing` / `created` | pending — wait for webhook |
