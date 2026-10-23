import express, { type NextFunction, type Request, type Response } from 'express';
import { payRouter } from './routes/pay.js';

export function createApp() {
  const app = express();
  app.disable('x-powered-by');
  app.get('/healthz', (_req, res) => res.json({ ok: true }));
  app.use(payRouter);
  app.use((err: Error, _req: Request, res: Response, _next: NextFunction) => {
    console.error('[oura-payment-link]', err.message);
    res.status(500).send('Internal error');
  });
  return app;
}
