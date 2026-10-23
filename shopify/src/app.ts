import express, { type NextFunction, type Request, type Response } from 'express';
import { installRouter } from './routes/install.js';
import { paymentsRouter } from './routes/payments.js';
import { webhooksRouter } from './routes/webhooks.js';

export function createApp() {
  const app = express();
  app.disable('x-powered-by');

  // No global body parser: HMAC-verified routes parse the raw body themselves.
  app.get('/healthz', (_req, res) => res.json({ ok: true }));

  app.use(installRouter);
  app.use(paymentsRouter);
  app.use(webhooksRouter);

  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  app.use((err: Error, _req: Request, res: Response, _next: NextFunction) => {
    console.error('[oura-shopify]', err.message);
    res.status(500).send('Internal error');
  });

  return app;
}
