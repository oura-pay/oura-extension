import { createCipheriv, createDecipheriv, randomBytes } from 'crypto';
import { mkdirSync, readFileSync, writeFileSync, existsSync } from 'fs';
import { dirname } from 'path';
import { config } from '../config.js';

// Encrypted-at-rest JSON store. Single-process MVP persistence.
// Production note: swap this module for Postgres — the public interface is the contract.

export type SessionState = 'pending' | 'resolved' | 'rejected';

interface Session {
  ouraPaymentId: string;
  gid: string; // Shopify PaymentSession gid
  shop: string;
  state: SessionState;
  redirectUrl?: string; // Shopify URL to send the buyer back to, captured on resolve/reject
}

interface Data {
  shops: Record<string, string>; // shop domain -> Shopify access token
  sessions: Record<string, Session>; // ouraPaymentId -> session
}

const KEY = config.ENCRYPTION_KEY_BYTES;
let cache: Data = { shops: {}, sessions: {} };

function encrypt(plain: string): Buffer {
  const iv = randomBytes(12);
  const cipher = createCipheriv('aes-256-gcm', KEY, iv);
  const ct = Buffer.concat([cipher.update(plain, 'utf8'), cipher.final()]);
  return Buffer.concat([iv, cipher.getAuthTag(), ct]); // iv(12) | tag(16) | ciphertext
}

function decrypt(blob: Buffer): string {
  const iv = blob.subarray(0, 12);
  const tag = blob.subarray(12, 28);
  const ct = blob.subarray(28);
  const decipher = createDecipheriv('aes-256-gcm', KEY, iv);
  decipher.setAuthTag(tag);
  return Buffer.concat([decipher.update(ct), decipher.final()]).toString('utf8');
}

function persist(): void {
  mkdirSync(dirname(config.DATA_FILE), { recursive: true });
  writeFileSync(config.DATA_FILE, encrypt(JSON.stringify(cache)));
}

export function loadStore(): void {
  if (!existsSync(config.DATA_FILE)) {
    persist();
    return;
  }
  cache = JSON.parse(decrypt(readFileSync(config.DATA_FILE)));
  cache.shops ??= {};
  cache.sessions ??= {};
}

export const store = {
  getShopToken(shop: string): string | null {
    return cache.shops[shop] ?? null;
  },
  setShopToken(shop: string, token: string): void {
    cache.shops[shop] = token;
    persist();
  },
  deleteShop(shop: string): void {
    delete cache.shops[shop];
    for (const [id, s] of Object.entries(cache.sessions)) {
      if (s.shop === shop) delete cache.sessions[id];
    }
    persist();
  },

  createSession(s: Omit<Session, 'state'>): void {
    cache.sessions[s.ouraPaymentId] = { ...s, state: 'pending' };
    persist();
  },
  getSession(ouraPaymentId: string): Session | null {
    return cache.sessions[ouraPaymentId] ?? null;
  },
  finalizeSession(ouraPaymentId: string, state: 'resolved' | 'rejected', redirectUrl: string): void {
    const s = cache.sessions[ouraPaymentId];
    if (!s) return;
    s.state = state;
    s.redirectUrl = redirectUrl;
    persist();
  },
};
