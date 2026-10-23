import { createHmac, timingSafeEqual, randomUUID } from 'crypto';

// Per-merchant Oura client + signature verification (Wix is multi-merchant: each Wix
// merchant supplies their own Oura credentials via merchantCredentials).
// Verification mirrors oura-backend/src/lib/signing.ts and returnSignature.ts.

export interface OuraCreds {
  apiBase: string;
  secretKey: string;
  webhookSecret: string;
}

function eqHex(a: string, b: string): boolean {
  try {
    const x = Buffer.from(a, 'hex');
    const y = Buffer.from(b, 'hex');
    return x.length === y.length && timingSafeEqual(x, y);
  } catch {
    return false;
  }
}

export function verifyWebhookSignature(rawBody: string, header: string, secret: string, tol = 300): boolean {
  if (!header) return false;
  const parts = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const t = parseInt(parts.t ?? '', 10);
  if (!t || Math.abs(Math.floor(Date.now() / 1000) - t) > tol) return false;
  const expected = createHmac('sha256', secret).update(`${t}.${rawBody}`).digest('hex');
  return eqHex(parts.v1 ?? '', expected);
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

export function verifyReturnSignature(q: ReturnParams, secret: string, tol = 600): boolean {
  const t = parseInt(q.timestamp ?? '', 10);
  if (!t || Math.abs(Math.floor(Date.now() / 1000) - t) > tol) return false;
  const canonical = [q.payment_id, q.status, q.amount, q.currency, q.method ?? '', q.reference ?? '', q.timestamp].join('|');
  const expected = createHmac('sha256', secret).update(canonical).digest('hex');
  return eqHex(q.signature ?? '', expected);
}

export interface OuraPayment {
  id: string;
  status: string;
  checkout_url: string;
}

export async function createPayment(
  creds: OuraCreds,
  input: { amount: number; reference: string; description?: string; returnUrl: string; metadata?: Record<string, unknown>; idempotencyKey?: string },
): Promise<OuraPayment> {
  const res = await fetch(`${creds.apiBase.replace(/\/$/, '')}/v1/payments`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${creds.secretKey}`,
      'Idempotency-Key': input.idempotencyKey ?? randomUUID(),
    },
    body: JSON.stringify({
      amount: input.amount,
      currency: 'NPR',
      methods: ['esewa', 'khalti', 'ime', 'connectips', 'fonepay'],
      reference: input.reference,
      description: input.description,
      return_url: input.returnUrl,
      metadata: input.metadata,
    }),
  });
  if (!res.ok) throw new Error(`Oura createPayment failed: ${res.status} ${await res.text()}`);
  return (await res.json()) as OuraPayment;
}
