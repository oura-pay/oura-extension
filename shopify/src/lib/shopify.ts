import { createHmac, timingSafeEqual } from 'crypto';
import { config } from '../config.js';

const SHOP_RE = /^[a-z0-9][a-z0-9-]*\.myshopify\.com$/i;

export function isValidShop(shop: string): boolean {
  return SHOP_RE.test(shop);
}

function eqBuf(a: Buffer, b: Buffer): boolean {
  return a.length === b.length && timingSafeEqual(a, b);
}

/**
 * Verify a request signed by Shopify with an HMAC over the raw body
 * (payment session requests + webhooks). Header is base64 HMAC-SHA256.
 */
export function verifyShopifyHmacBody(rawBody: Buffer, hmacHeaderBase64: string): boolean {
  if (!hmacHeaderBase64) return false;
  const digest = createHmac('sha256', config.SHOPIFY_API_SECRET).update(rawBody).digest();
  try {
    return eqBuf(digest, Buffer.from(hmacHeaderBase64, 'base64'));
  } catch {
    return false;
  }
}

/** Verify the HMAC on an OAuth callback query string. */
export function verifyOAuthHmac(query: Record<string, string>): boolean {
  const { hmac, signature, ...rest } = query;
  if (!hmac) return false;
  const message = Object.keys(rest)
    .sort()
    .map((k) => `${k}=${rest[k]}`)
    .join('&');
  const digest = createHmac('sha256', config.SHOPIFY_API_SECRET).update(message).digest('hex');
  return eqBuf(Buffer.from(digest, 'hex'), Buffer.from(hmac, 'hex'));
}

export function buildInstallUrl(shop: string, state: string): string {
  const params = new URLSearchParams({
    client_id: config.SHOPIFY_API_KEY,
    scope: config.SHOPIFY_SCOPES,
    redirect_uri: `${config.APP_URL}/shopify/auth/callback`,
    state,
  });
  return `https://${shop}/admin/oauth/authorize?${params.toString()}`;
}

export async function exchangeCodeForToken(shop: string, code: string): Promise<string> {
  const res = await fetch(`https://${shop}/admin/oauth/access_token`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      client_id: config.SHOPIFY_API_KEY,
      client_secret: config.SHOPIFY_API_SECRET,
      code,
    }),
  });
  if (!res.ok) throw new Error(`Token exchange failed: ${res.status} ${await res.text()}`);
  const json = (await res.json()) as { access_token?: string };
  if (!json.access_token) throw new Error('Token exchange returned no access_token');
  return json.access_token;
}

// --- Payments Apps API (offsite finalization) ---

async function paymentsGraphql<T>(shop: string, token: string, query: string, variables: unknown): Promise<T> {
  const res = await fetch(`https://${shop}/payments_apps/api/${config.SHOPIFY_API_VERSION}/graphql.json`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Shopify-Access-Token': token },
    body: JSON.stringify({ query, variables }),
  });
  if (!res.ok) throw new Error(`Payments Apps API ${res.status}: ${await res.text()}`);
  const body = (await res.json()) as { data?: T; errors?: unknown };
  if (body.errors) throw new Error(`Payments Apps API errors: ${JSON.stringify(body.errors)}`);
  if (!body.data) throw new Error('Payments Apps API returned no data');
  return body.data;
}

interface SessionMutationResult {
  paymentSession: {
    id: string;
    nextAction?: { context?: { redirectUrl?: string } } | null;
  } | null;
  userErrors: { field: string[]; message: string }[];
}

const RESOLVE = `
mutation Resolve($id: ID!) {
  paymentSessionResolve(id: $id) {
    paymentSession {
      id
      nextAction { action context { ... on PaymentSessionActionsRedirect { redirectUrl } } }
    }
    userErrors { field message }
  }
}`;

const REJECT = `
mutation Reject($id: ID!, $reason: PaymentSessionRejectionReasonInput!) {
  paymentSessionReject(id: $id, reason: $reason) {
    paymentSession {
      id
      nextAction { action context { ... on PaymentSessionActionsRedirect { redirectUrl } } }
    }
    userErrors { field message }
  }
}`;

/** Resolve a payment session as successful. Returns the Shopify URL to send the buyer back to. */
export async function resolvePaymentSession(shop: string, token: string, gid: string): Promise<string> {
  const data = await paymentsGraphql<{ paymentSessionResolve: SessionMutationResult }>(shop, token, RESOLVE, { id: gid });
  const r = data.paymentSessionResolve;
  if (r.userErrors.length) throw new Error(`paymentSessionResolve: ${JSON.stringify(r.userErrors)}`);
  const url = r.paymentSession?.nextAction?.context?.redirectUrl;
  if (!url) throw new Error('paymentSessionResolve returned no redirectUrl');
  return url;
}

/** Reject a payment session. Returns the Shopify URL to send the buyer back to. */
export async function rejectPaymentSession(shop: string, token: string, gid: string, merchantMessage: string): Promise<string> {
  const data = await paymentsGraphql<{ paymentSessionReject: SessionMutationResult }>(shop, token, REJECT, {
    id: gid,
    reason: { code: 'PROCESSING_ERROR', merchantMessage },
  });
  const r = data.paymentSessionReject;
  if (r.userErrors.length) throw new Error(`paymentSessionReject: ${JSON.stringify(r.userErrors)}`);
  const url = r.paymentSession?.nextAction?.context?.redirectUrl;
  if (!url) throw new Error('paymentSessionReject returned no redirectUrl');
  return url;
}
