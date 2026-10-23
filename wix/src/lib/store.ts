import { createCipheriv, createDecipheriv, randomBytes } from 'crypto';
import { mkdirSync, readFileSync, writeFileSync, existsSync } from 'fs';
import { dirname } from 'path';
import { config } from '../config.js';
import type { OuraCreds } from './oura.js';

// Encrypted-at-rest transaction store. Production note: swap for Postgres behind this interface.

export type TxState = 'pending' | 'approved' | 'declined';

export interface WixReturnUrls {
  successUrl?: string;
  errorUrl?: string;
  cancelUrl?: string;
  pendingUrl?: string;
}

export interface Transaction {
  ouraPaymentId: string;
  wixTransactionId: string;
  wixMerchantId: string;
  creds: OuraCreds;
  returnUrls: WixReturnUrls;
  state: TxState;
}

interface Data {
  transactions: Record<string, Transaction>; // keyed by ouraPaymentId
}

const KEY = config.ENCRYPTION_KEY_BYTES;
let cache: Data = { transactions: {} };

function encrypt(plain: string): Buffer {
  const iv = randomBytes(12);
  const cipher = createCipheriv('aes-256-gcm', KEY, iv);
  const ct = Buffer.concat([cipher.update(plain, 'utf8'), cipher.final()]);
  return Buffer.concat([iv, cipher.getAuthTag(), ct]);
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
  cache.transactions ??= {};
}

export const store = {
  create(tx: Omit<Transaction, 'state'>): void {
    cache.transactions[tx.ouraPaymentId] = { ...tx, state: 'pending' };
    persist();
  },
  get(ouraPaymentId: string): Transaction | null {
    return cache.transactions[ouraPaymentId] ?? null;
  },
  setState(ouraPaymentId: string, state: TxState): void {
    const tx = cache.transactions[ouraPaymentId];
    if (tx) {
      tx.state = state;
      persist();
    }
  },
};
