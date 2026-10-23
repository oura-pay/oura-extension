import 'dotenv/config';
import { readFileSync } from 'fs';
import { z } from 'zod';

const schema = z.object({
  PORT: z.coerce.number().int().min(1).max(65535).default(3100),
  APP_URL: z.string().url(),
  WIX_PUBLIC_KEY: z.string().optional(),
  WIX_PUBLIC_KEY_FILE: z.string().optional(),
  WIX_APP_ID: z.string().optional(),
  WIX_APP_SECRET: z.string().optional(),
  ENCRYPTION_KEY: z
    .string()
    .min(1)
    .refine((s) => Buffer.from(s, 'base64').length === 32, 'ENCRYPTION_KEY must decode to 32 bytes'),
  DATA_FILE: z.string().default('./data/store.enc'),
});

const parsed = schema.safeParse(process.env);
if (!parsed.success) {
  console.error('Invalid environment configuration:\n', parsed.error.flatten().fieldErrors);
  process.exit(1);
}

const d = parsed.data;
const publicKey = d.WIX_PUBLIC_KEY
  ? d.WIX_PUBLIC_KEY.replace(/\\n/g, '\n')
  : d.WIX_PUBLIC_KEY_FILE
    ? readFileSync(d.WIX_PUBLIC_KEY_FILE, 'utf8')
    : '';

export const config = {
  ...d,
  APP_URL: d.APP_URL.replace(/\/$/, ''),
  WIX_PUBLIC_KEY: publicKey,
  ENCRYPTION_KEY_BYTES: Buffer.from(d.ENCRYPTION_KEY, 'base64'),
};
