import { describe, it, expect, beforeAll } from 'vitest';
import { createHmac } from 'crypto';

const LINK_SECRET = 'link_test_secret';
const WEBHOOK_SECRET = 'whsec_link_test';

process.env.APP_URL = 'https://pay.example.com';
process.env.OURA_API_BASE = 'https://api.example.com';
process.env.OURA_SECRET_KEY = 'sk_test';
process.env.OURA_WEBHOOK_SECRET = WEBHOOK_SECRET;
process.env.LINK_SECRET = LINK_SECRET;

let link: typeof import('../src/lib/link.js');
let oura: typeof import('../src/lib/oura.js');

beforeAll(async () => {
  link = await import('../src/lib/link.js');
  oura = await import('../src/lib/oura.js');
});

describe('pay-link signing (anti-tamper)', () => {
  it('accepts a valid link', () => {
    const sig = link.signLink(100000, 'NPR', 'https://shop/thanks');
    expect(link.verifyLink(100000, 'NPR', 'https://shop/thanks', sig)).toBe(true);
  });
  it('rejects a tampered amount', () => {
    const sig = link.signLink(100000, 'NPR', 'https://shop/thanks');
    expect(link.verifyLink(1, 'NPR', 'https://shop/thanks', sig)).toBe(false);
  });
  it('rejects a tampered redirect', () => {
    const sig = link.signLink(100000, 'NPR', 'https://shop/thanks');
    expect(link.verifyLink(100000, 'NPR', 'https://evil/grab', sig)).toBe(false);
  });
});

describe('redirect signing (M2 — open-redirect fix)', () => {
  it('accepts the redirect it issued', () => {
    const sig = link.signRedirect('https://shop/thanks');
    expect(link.verifyRedirect('https://shop/thanks', sig)).toBe(true);
  });
  it('rejects a substituted redirect with a stale signature', () => {
    const sig = link.signRedirect('https://shop/thanks');
    expect(link.verifyRedirect('https://evil.example/phish', sig)).toBe(false);
  });
  it('rejects a missing signature', () => {
    expect(link.verifyRedirect('https://evil.example/phish', '')).toBe(false);
  });
});

describe('Oura return signature', () => {
  it('accepts a valid return', () => {
    const p = {
      payment_id: 'pay_1',
      status: 'succeeded',
      amount: '100000',
      currency: 'NPR',
      method: 'esewa',
      reference: 'link_x',
      timestamp: String(Math.floor(Date.now() / 1000)),
    };
    const canonical = [p.payment_id, p.status, p.amount, p.currency, p.method, p.reference, p.timestamp].join('|');
    const signature = createHmac('sha256', WEBHOOK_SECRET).update(canonical).digest('hex');
    expect(oura.verifyReturnSignature({ ...p, signature } as any)).toBe(true);
  });
});
