import { store } from './store.js';
import { submitWixEvent } from './wix.js';

// Serialize finalization per Oura payment so the webhook and browser return resolve once.
const chain = new Map<string, Promise<unknown>>();
function withLock<T>(key: string, fn: () => Promise<T>): Promise<T> {
  const prev = chain.get(key) ?? Promise.resolve();
  const run = prev.then(fn, fn);
  chain.set(key, run.catch(() => {}));
  return run;
}

/** Idempotently report the outcome of an Oura payment to Wix. */
export function finalize(ouraPaymentId: string, succeeded: boolean): Promise<'approved' | 'declined' | 'unknown'> {
  return withLock(ouraPaymentId, async () => {
    const tx = store.get(ouraPaymentId);
    if (!tx) return 'unknown';
    if (tx.state !== 'pending') return tx.state;

    await submitWixEvent({
      wixTransactionId: tx.wixTransactionId,
      pluginTransactionId: tx.ouraPaymentId,
      approved: succeeded,
    });

    const state = succeeded ? 'approved' : 'declined';
    store.setState(ouraPaymentId, state);
    return state;
  });
}
