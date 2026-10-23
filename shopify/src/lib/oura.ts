import { createHmac, timingSafeEqual, randomUUID } from 'crypto';
import { config } from '../config.js';

// --- Signature verification (mirrors oura-backend/src/lib/signing.ts + returnSignature.ts) ---

function eqHex(a: string, b: string): boolean {
  try {
    const x = Buffer.from(a, 'hex');
    const y = Buffer.from(b, 'hex');
    return x.length === y.length && timingSafeEqual(x, y);
  } catch {
    return false;
  }
}

/** Verify an X-Oura-Signature header (`t=<unix>,v1=<hex>`) over the raw request body. */
export function verifyWebhookSignature(rawBody: string, header: string, toleranceSeconds = 300): boolean {
  if (!header) return false;
  const parts = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const t = parseInt(parts.t ?? '', 10);
  const presented = parts.v1 ?? '';
  if (!t || !presented) return false;
  if (Math.abs(Math.floor(Date.now() / 1000) - t) > toleranceSeconds) return false;
  const expected = createHmac('sha256', config.OURA_WEBHOOK_SECRET).update(`${t}.${rawBody}`).digest('hex');
  return eqHex(presented, expected);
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

/** Verify Oura's signed return-URL query params. */
export function verifyReturnSignature(q: ReturnParams, toleranceSeconds = 600): boolean {
  const t = parseInt(q.timestamp ?? '', 10);
  if (!t || Math.abs(Math.floor(Date.now() / 1000) - t) > toleranceSeconds) return false;
  const canonical = [
    q.payment_id,
    q.status,
    q.amount,
    q.currency,
    q.method ?? '',
    q.reference ?? '',
    q.timestamp,
  ].join('|');
  const expected = createHmac('sha256', config.OURA_WEBHOOK_SECRET).update(canonical).digest('hex');
  return eqHex(q.signature ?? '', expected);
}

// --- API client ---

export interface OuraPayment {
  id: string;
  status: string;
  amount: number;
  currency: string;
  checkout_url: string;
}

export async function createPayment(input: {
  amount: number; // paisa
  reference: string;
  description?: string;
  returnUrl: string;
  metadata?: Record<string, unknown>;
  idempotencyKey?: string;
}): Promise<OuraPayment> {
  const res = await fetch(`${config.OURA_API_BASE}/v1/payments`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${config.OURA_SECRET_KEY}`,
      'Idempotency-Key': input.idempotencyKey ?? randomUUID(),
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
  if (!res.ok) {
    throw new Error(`Oura createPayment failed: ${res.status} ${await res.text()}`);
  }
  return (await res.json()) as OuraPayment;
}

export async function getPayment(id: string): Promise<OuraPayment> {
  const res = await fetch(`${config.OURA_API_BASE}/v1/payments/${encodeURIComponent(id)}`, {
    headers: { Authorization: `Bearer ${config.OURA_SECRET_KEY}` },
  });
  if (!res.ok) {
    throw new Error(`Oura getPayment failed: ${res.status} ${await res.text()}`);
  }
  return (await res.json()) as OuraPayment;
}
