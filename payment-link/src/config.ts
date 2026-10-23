import 'dotenv/config';
import { z } from 'zod';

const schema = z.object({
  PORT: z.coerce.number().int().min(1).max(65535).default(3200),
  APP_URL: z.string().url(),
  OURA_API_BASE: z.string().url(),
  OURA_SECRET_KEY: z.string().min(1),
  OURA_WEBHOOK_SECRET: z.string().min(1),
  OURA_METHODS: z
    .string()
    .default('esewa,khalti,ime,connectips,fonepay')
    .transform((s) => s.split(',').map((m) => m.trim()).filter(Boolean)),
  OURA_CURRENCY: z.string().default('NPR'),
  LINK_SECRET: z.string().min(1),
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
};
