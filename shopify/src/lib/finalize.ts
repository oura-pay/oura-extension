import { store } from './store.js';
import { resolvePaymentSession, rejectPaymentSession } from './shopify.js';

// Serialize finalization per Oura payment so the authoritative webhook and the browser
// return can't both resolve the same session concurrently.
const chain = new Map<string, Promise<unknown>>();
function withLock<T>(key: string, fn: () => Promise<T>): Promise<T> {
  const prev = chain.get(key) ?? Promise.resolve();
  const run = prev.then(fn, fn);
  chain.set(key, run.catch(() => {}));
  return run;
}

/**
 * Idempotently finalize the Shopify payment session behind an Oura payment.
 * Returns the Shopify URL to send the buyer back to, or null if the session is unknown.
 */
export function finalizePayment(
  ouraPaymentId: string,
  succeeded: boolean,
  failureMessage = 'Payment was not completed',
): Promise<string | null> {
  return withLock(ouraPaymentId, async () => {
    const session = store.getSession(ouraPaymentId);
    if (!session) return null;
    if (session.state !== 'pending') return session.redirectUrl ?? null;

    const token = store.getShopToken(session.shop);
    if (!token) throw new Error(`No Shopify access token for shop ${session.shop}`);

    const redirectUrl = succeeded
      ? await resolvePaymentSession(session.shop, token, session.gid)
      : await rejectPaymentSession(session.shop, token, session.gid, failureMessage);

    store.finalizeSession(ouraPaymentId, succeeded ? 'resolved' : 'rejected', redirectUrl);
    return redirectUrl;
  });
}
