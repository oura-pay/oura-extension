import 'dotenv/config';
import { z } from 'zod';

const schema = z.object({
  PORT: z.coerce.number().int().min(1).max(65535).default(3000),
  APP_URL: z.string().url(),

  SHOPIFY_API_KEY: z.string().min(1),
  SHOPIFY_API_SECRET: z.string().min(1),
  SHOPIFY_API_VERSION: z.string().default('2025-01'),
  SHOPIFY_SCOPES: z.string().default(''),

  OURA_API_BASE: z.string().url(),
  OURA_SECRET_KEY: z.string().min(1),
  OURA_WEBHOOK_SECRET: z.string().min(1),
  OURA_METHODS: z
    .string()
    .default('esewa,khalti,ime,connectips,fonepay')
    .transform((s) => s.split(',').map((m) => m.trim()).filter(Boolean)),
  OURA_CURRENCY: z.string().default('NPR'),

  ENCRYPTION_KEY: z
    .string()
    .min(1)
    .refine((s) => Buffer.from(s, 'base64').length === 32, 'ENCRYPTION_KEY must decode to 32 bytes (openssl rand -base64 32)'),
  DATA_FILE: z.string().default('./data/store.enc'),
});

const parsed = schema.safeParse(process.env);
if (!parsed.success) {
  console.error('Invalid environment configuration:\n', parsed.error.flatten().fieldErrors);
  process.exit(1);
}

export const config = {
  ...parsed.data,
  OURA_API_BASE: parsed.data.OURA_API_BASE.replace(/\/$/, ''),
  APP_URL: parsed.data.APP_URL.replace(/\/$/, ''),
  ENCRYPTION_KEY_BYTES: Buffer.from(parsed.data.ENCRYPTION_KEY, 'base64'),
};
