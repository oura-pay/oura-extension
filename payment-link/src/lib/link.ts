import { createHmac, timingSafeEqual } from 'crypto';
import { config } from '../config.js';

// A pay-link signs the tamper-sensitive fields so the amount/destination cannot be edited
// in the URL by the buyer. The merchant generates links with `npm run make-link`.

function canonical(amount: number, currency: string, redirect: string): string {
  return [amount, currency, redirect].join('|');
}

export function signLink(amount: number, currency: string, redirect: string): string {
  return createHmac('sha256', config.LINK_SECRET).update(canonical(amount, currency, redirect)).digest('hex');
}

export function verifyLink(amount: number, currency: string, redirect: string, sig: string): boolean {
  const expected = signLink(amount, currency, redirect);
  try {
    const a = Buffer.from(sig, 'hex');
    const b = Buffer.from(expected, 'hex');
    return a.length === b.length && timingSafeEqual(a, b);
  } catch {
    return false;
  }
}

// SECURITY (M2): the post-payment redirect destination is not part of Oura's return-signature
// canonical, so /return must independently prove the redirect was the one we issued at /pay.
// Binding it to LINK_SECRET closes the open-redirect: a tampered &redirect fails verification.
export function signRedirect(redirect: string): string {
  return createHmac('sha256', config.LINK_SECRET).update(`redirect|${redirect}`).digest('hex');
}

export function verifyRedirect(redirect: string, sig: string): boolean {
  const expected = signRedirect(redirect);
  try {
    const a = Buffer.from(sig, 'hex');
    const b = Buffer.from(expected, 'hex');
    return a.length === b.length && timingSafeEqual(a, b);
  } catch {
    return false;
  }
}
