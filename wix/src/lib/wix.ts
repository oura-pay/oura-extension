import { createHash } from 'crypto';
import jwt from 'jsonwebtoken';
import { config } from '../config.js';

/**
 * Verify the `Digest: JWT=<token>` header Wix sends with every SPI request.
 * The JWT is signed by Wix (RS256) with the public key from your Dev Center app.
 * When the token carries a body digest claim, we also bind it to the raw body.
 */
export function verifyWixDigest(rawBody: Buffer, digestHeader: string | undefined): boolean {
  if (!config.WIX_PUBLIC_KEY) {
    // Fail closed: refuse to process unverifiable requests in production.
    return false;
  }
  if (!digestHeader) return false;
  const m = digestHeader.match(/JWT=(.+)$/);
  if (!m || !m[1]) return false;
  const token = m[1].trim();

  let payload: Record<string, unknown>;
  try {
    payload = jwt.verify(token, config.WIX_PUBLIC_KEY, { algorithms: ['RS256'] }) as Record<string, unknown>;
  } catch {
    return false;
  }

  // If Wix included a SHA-256 body digest claim, bind the signature to this exact body.
  const claim = (payload.digest ?? payload.bodyDigest ?? payload.hash) as string | undefined;
  if (claim) {
    const computed = createHash('sha256').update(rawBody).digest('base64');
    return claim === computed;
  }
  return true;
}

/**
 * Notify Wix of the final transaction outcome (Submit Event).
 *
 * Wix expects the provider to report the resolved status out-of-band after an async
 * (redirect) payment. Confirm the exact endpoint + auth for your app in the Wix Dev
 * Center — the event semantics (approved / declined with the two transaction ids) are stable.
 */
export async function submitWixEvent(params: {
  wixTransactionId: string;
  pluginTransactionId: string;
  approved: boolean;
  reasonCode?: number;
}): Promise<void> {
  const event = {
    event: {
      transaction: {
        wixTransactionId: params.wixTransactionId,
        pluginTransactionId: params.pluginTransactionId,
        ...(params.approved ? {} : { reasonCode: params.reasonCode ?? 3000 }),
      },
    },
  };

  const res = await fetch('https://www.wixapis.com/payments-provider-spi/v1/submit-event', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      // Outbound auth: app-level token. Confirm the scheme for your app in the Dev Center.
      ...(config.WIX_APP_SECRET ? { Authorization: config.WIX_APP_SECRET } : {}),
      ...(config.WIX_APP_ID ? { 'wix-app-id': config.WIX_APP_ID } : {}),
    },
    body: JSON.stringify(event),
  });
  if (!res.ok) {
    throw new Error(`Wix submitEvent failed: ${res.status} ${await res.text()}`);
  }
}
