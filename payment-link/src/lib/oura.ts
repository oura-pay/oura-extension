import { createHmac, timingSafeEqual, randomUUID } from 'crypto';
import { config } from '../config.js';

function eqHex(a: string, b: string): boolean {
  try {
    const x = Buffer.from(a, 'hex');
    const y = Buffer.from(b, 'hex');
    return x.length === y.length && timingSafeEqual(x, y);
  } catch {
    return false;
  }
}

export interface ReturnParams {
  payment_id: string;
  status: string;
  amount: string;
  currency: string;
  method?: string;
  reference?: string;
  timestamp: string;
  signature: string;
}

/** Verify Oura's signed return-URL params (mirrors oura-backend returnSignature.ts). */
export function verifyReturnSignature(q: ReturnParams, tol = 600): boolean {
  const t = parseInt(q.timestamp ?? '', 10);
  if (!t || Math.abs(Math.floor(Date.now() / 1000) - t) > tol) return false;
  const canonical = [q.payment_id, q.status, q.amount, q.currency, q.method ?? '', q.reference ?? '', q.timestamp].join('|');
  const expected = createHmac('sha256', config.OURA_WEBHOOK_SECRET).update(canonical).digest('hex');
  return eqHex(q.signature ?? '', expected);
}

export interface OuraPayment {
  id: string;
  checkout_url: string;
}

export async function createPayment(input: {
  amount: number;
  reference: string;
  description?: string;
  returnUrl: string;
  metadata?: Record<string, unknown>;
}): Promise<OuraPayment> {
  const res = await fetch(`${config.OURA_API_BASE}/v1/payments`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${config.OURA_SECRET_KEY}`,
      'Idempotency-Key': randomUUID(),
    },
    body: JSON.stringify({
      amount: input.amount,
      currency: config.OURA_CURRENCY,
      methods: config.OURA_METHODS,
      reference: input.reference,
      description: input.description,
      return_url: input.returnUrl,
      metadata: input.metadata,
    }),
  });
  if (!res.ok) throw new Error(`Oura createPayment failed: ${res.status} ${await res.text()}`);
  return (await res.json()) as OuraPayment;
}
