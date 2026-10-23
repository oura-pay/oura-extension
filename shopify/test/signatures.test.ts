import { describe, it, expect, beforeAll } from 'vitest';
import { createHmac } from 'crypto';

// These signatures are produced exactly as oura-backend/src/lib/signing.ts and
// returnSignature.ts produce them; the verifiers must accept valid and reject tampered.
const WEBHOOK_SECRET = 'whsec_test_abc123';
const SHOPIFY_SECRET = 'shpss_test_xyz789';

process.env.APP_URL = 'https://connector.example.com';
process.env.SHOPIFY_API_KEY = 'apikey';
process.env.SHOPIFY_API_SECRET = SHOPIFY_SECRET;
process.env.OURA_API_BASE = 'https://api.example.com';
process.env.OURA_SECRET_KEY = 'sk_test_1';
process.env.OURA_WEBHOOK_SECRET = WEBHOOK_SECRET;
process.env.ENCRYPTION_KEY = Buffer.alloc(32, 9).toString('base64');

let oura: typeof import('../src/lib/oura.js');
let shopify: typeof import('../src/lib/shopify.js');

beforeAll(async () => {
  oura = await import('../src/lib/oura.js');
  shopify = await import('../src/lib/shopify.js');
});

function ouraWebhookHeader(body: string, secret = WEBHOOK_SECRET, t = Math.floor(Date.now() / 1000)) {
  const v1 = createHmac('sha256', secret).update(`${t}.${body}`).digest('hex');
  return `t=${t},v1=${v1}`;
}

function ouraReturnSig(p: Record<string, string>, secret = WEBHOOK_SECRET) {
  const canonical = [p.payment_id, p.status, p.amount, p.currency, p.method ?? '', p.reference ?? '', p.timestamp].join('|');
  return createHmac('sha256', secret).update(canonical).digest('hex');
}

describe('Oura webhook signature', () => {
  const body = JSON.stringify({ id: 'pay_1', type: 'payment.succeeded', data: { payment_id: 'pay_1' } });

  it('accepts a valid signature', () => {
    expect(oura.verifyWebhookSignature(body, ouraWebhookHeader(body))).toBe(true);
  });
  it('rejects a tampered body', () => {
    expect(oura.verifyWebhookSignature(body + 'x', ouraWebhookHeader(body))).toBe(false);
  });
  it('rejects the wrong secret', () => {
    expect(oura.verifyWebhookSignature(body, ouraWebhookHeader(body, 'wrong'))).toBe(false);
  });
  it('rejects a stale timestamp', () => {
    const old = Math.floor(Date.now() / 1000) - 10_000;
    expect(oura.verifyWebhookSignature(body, ouraWebhookHeader(body, WEBHOOK_SECRET, old))).toBe(false);
  });
  it('rejects a malformed header', () => {
    expect(oura.verifyWebhookSignature(body, 'garbage')).toBe(false);
  });
});

describe('Oura return signature', () => {
  const base = () => ({
    payment_id: 'pay_2',
    status: 'succeeded',
    amount: '100000',
    currency: 'NPR',
    method: 'khalti',
    reference: 'order-9',
    timestamp: String(Math.floor(Date.now() / 1000)),
  });

  it('accepts a valid signature', () => {
    const p = base();
    expect(oura.verifyReturnSignature({ ...p, signature: ouraReturnSig(p) } as any)).toBe(true);
  });
  it('accepts when optional method/reference are absent', () => {
    const p = { payment_id: 'pay_3', status: 'failed', amount: '500', currency: 'NPR', timestamp: String(Math.floor(Date.now() / 1000)) };
    expect(oura.verifyReturnSignature({ ...p, signature: ouraReturnSig(p) } as any)).toBe(true);
  });
  it('rejects a tampered amount', () => {
    const p = base();
    const sig = ouraReturnSig(p);
    expect(oura.verifyReturnSignature({ ...p, amount: '1', signature: sig } as any)).toBe(false);
  });
  it('rejects a stale timestamp', () => {
    const p = { ...base(), timestamp: String(Math.floor(Date.now() / 1000) - 10_000) };
    expect(oura.verifyReturnSignature({ ...p, signature: ouraReturnSig(p) } as any)).toBe(false);
  });
});

describe('Shopify HMAC', () => {
  it('verifies a body HMAC (base64)', () => {
    const raw = Buffer.from(JSON.stringify({ gid: 'gid://shopify/PaymentSession/1', amount: '10.00' }));
    const header = createHmac('sha256', SHOPIFY_SECRET).update(raw).digest('base64');
    expect(shopify.verifyShopifyHmacBody(raw, header)).toBe(true);
    expect(shopify.verifyShopifyHmacBody(Buffer.from('tampered'), header)).toBe(false);
  });

  it('verifies an OAuth query HMAC (sorted, hex)', () => {
    const params: Record<string, string> = { code: 'abc', shop: 'demo.myshopify.com', state: 's1', timestamp: '123' };
    const message = Object.keys(params).sort().map((k) => `${k}=${params[k]}`).join('&');
    const hmac = createHmac('sha256', SHOPIFY_SECRET).update(message).digest('hex');
    expect(shopify.verifyOAuthHmac({ ...params, hmac })).toBe(true);
    expect(shopify.verifyOAuthHmac({ ...params, hmac, shop: 'evil.myshopify.com' })).toBe(false);
  });

  it('validates shop domains', () => {
    expect(shopify.isValidShop('demo.myshopify.com')).toBe(true);
    expect(shopify.isValidShop('evil.com')).toBe(false);
    expect(shopify.isValidShop('a.myshopify.com.evil.com')).toBe(false);
  });
});
