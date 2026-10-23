import { describe, it, expect } from 'vitest';
import { createHmac } from 'crypto';
import { verifyWebhookSignature, verifyReturnSignature } from '../src/lib/oura.js';

const SECRET = 'whsec_wix_test';

describe('Oura webhook signature (per-merchant secret)', () => {
  const body = JSON.stringify({ id: 'pay_1', type: 'payment.succeeded', data: { payment_id: 'pay_1' } });
  const header = (t: number, secret = SECRET) => `t=${t},v1=${createHmac('sha256', secret).update(`${t}.${body}`).digest('hex')}`;

  it('accepts valid', () => {
    expect(verifyWebhookSignature(body, header(Math.floor(Date.now() / 1000)), SECRET)).toBe(true);
  });
  it('rejects tampered body', () => {
    expect(verifyWebhookSignature(body + 'x', header(Math.floor(Date.now() / 1000)), SECRET)).toBe(false);
  });
  it('rejects wrong secret', () => {
    expect(verifyWebhookSignature(body, header(Math.floor(Date.now() / 1000), 'nope'), SECRET)).toBe(false);
  });
  it('rejects stale', () => {
    expect(verifyWebhookSignature(body, header(Math.floor(Date.now() / 1000) - 10_000), SECRET)).toBe(false);
  });
});

describe('Oura return signature (per-merchant secret)', () => {
  const p = {
    payment_id: 'pay_2',
    status: 'succeeded',
    amount: '100000',
    currency: 'NPR',
    method: 'khalti',
    reference: 'wixtx',
    timestamp: String(Math.floor(Date.now() / 1000)),
  };
  const sig = (x: typeof p, secret = SECRET) =>
    createHmac('sha256', secret).update([x.payment_id, x.status, x.amount, x.currency, x.method, x.reference, x.timestamp].join('|')).digest('hex');

  it('accepts valid', () => {
    expect(verifyReturnSignature({ ...p, signature: sig(p) }, SECRET)).toBe(true);
  });
  it('rejects tampered amount', () => {
    expect(verifyReturnSignature({ ...p, amount: '1', signature: sig(p) }, SECRET)).toBe(false);
  });
});
