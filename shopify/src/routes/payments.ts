import express, { Router } from 'express';
import { config } from '../config.js';
import { verifyShopifyHmacBody, isValidShop } from '../lib/shopify.js';
import { createPayment, verifyReturnSignature, verifyWebhookSignature, type ReturnParams } from '../lib/oura.js';
import { finalizePayment } from '../lib/finalize.js';
import { store } from '../lib/store.js';

export const paymentsRouter = Router();

const rawBody = express.raw({ type: '*/*', limit: '1mb' });

// POST /shopify/payments/session
// Shopify's offsite "payment session URL". Verify HMAC, open an Oura payment,
// respond with the offsite checkout URL Shopify should redirect the buyer to.
paymentsRouter.post('/shopify/payments/session', rawBody, async (req, res, next) => {
  try {
    const raw = req.body as Buffer;
    if (!verifyShopifyHmacBody(raw, req.header('X-Shopify-Hmac-Sha256') ?? '')) {
      return res.status(401).send('HMAC validation failed');
    }
    const shop = req.header('Shopify-Shop-Domain') ?? '';
    if (!isValidShop(shop) || !store.getShopToken(shop)) {
      return res.status(404).send('Shop not installed');
    }

    const s = JSON.parse(raw.toString('utf8')) as {
      id: string;
      gid: string;
      group?: string;
      amount: string;
      currency: string;
    };

    if (String(s.currency).toUpperCase() !== config.OURA_CURRENCY) {
      return res.status(422).json({ message: `Unsupported currency ${s.currency}` });
    }
    const paisa = Math.round(parseFloat(s.amount) * 100);
    if (!Number.isFinite(paisa) || paisa <= 0) {
      return res.status(422).json({ message: 'Invalid amount' });
    }

    const payment = await createPayment({
      amount: paisa,
      reference: s.gid,
      description: `Shopify order (${shop})`,
      returnUrl: `${config.APP_URL}/shopify/oura/return`,
      metadata: { shop, shopify_gid: s.gid, group: s.group },
      idempotencyKey: s.id, // Shopify's per-attempt id == our idempotency key
    });

    store.createSession({ ouraPaymentId: payment.id, gid: s.gid, shop });
    res.status(200).json({ redirect_url: payment.checkout_url });
  } catch (e) {
    next(e);
  }
});

// GET /shopify/oura/return — buyer's browser comes back from Oura checkout (UX hint).
paymentsRouter.get('/shopify/oura/return', async (req, res, next) => {
  try {
    const q = req.query as unknown as ReturnParams;
    if (!verifyReturnSignature(q)) return res.status(401).send('Invalid signature');

    const redirectUrl = await finalizePayment(
      q.payment_id,
      q.status === 'succeeded',
      'Payment was not completed at Oura',
    );
    if (redirectUrl) return res.redirect(redirectUrl);
    return res.status(202).send('Payment is processing — you can close this window.');
  } catch (e) {
    next(e);
  }
});

// POST /shopify/oura/webhook — authoritative server-to-server confirmation from Oura.
paymentsRouter.post('/shopify/oura/webhook', rawBody, async (req, res) => {
  const raw = (req.body as Buffer).toString('utf8');
  if (!verifyWebhookSignature(raw, req.header('X-Oura-Signature') ?? '')) {
    return res.status(401).send('Invalid signature');
  }
  try {
    const event = JSON.parse(raw) as { type?: string; id?: string; data?: { payment_id?: string } };
    const paymentId = event.data?.payment_id ?? event.id;
    if (paymentId) {
      if (event.type === 'payment.succeeded') {
        await finalizePayment(paymentId, true);
      } else if (event.type === 'payment.failed' || event.type === 'payment.expired') {
        await finalizePayment(paymentId, false, `Oura reported ${event.type}`);
      }
    }
    res.status(200).send('ok');
  } catch {
    // Non-2xx tells Oura to retry with backoff.
    res.status(500).send('error');
  }
});
