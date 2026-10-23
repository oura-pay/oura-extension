import express, { Router } from 'express';
import { config } from '../config.js';
import { verifyWixDigest } from '../lib/wix.js';
import { createPayment, verifyReturnSignature, verifyWebhookSignature, type OuraCreds, type ReturnParams } from '../lib/oura.js';
import { store } from '../lib/store.js';
import { finalize } from '../lib/finalize.js';

export const wixRouter = Router();
const rawBody = express.raw({ type: '*/*', limit: '1mb' });

function credsFrom(merchantCredentials: Record<string, string> | undefined): OuraCreds | null {
  if (!merchantCredentials) return null;
  const apiBase = merchantCredentials.api_base;
  const secretKey = merchantCredentials.secret_key;
  const webhookSecret = merchantCredentials.webhook_secret;
  if (!apiBase || !secretKey || !webhookSecret) return null;
  return { apiBase, secretKey, webhookSecret };
}

// POST /wix/connect-account — merchant connects Oura in their Wix dashboard.
wixRouter.post('/wix/connect-account', rawBody, (req, res) => {
  if (!verifyWixDigest(req.body as Buffer, req.header('Digest'))) {
    return res.status(401).json({ reasonCode: 2002, errorMessage: 'Invalid signature' });
  }
  const body = JSON.parse((req.body as Buffer).toString('utf8'));
  const creds = credsFrom(body.credentials ?? body.merchantCredentials);
  if (!creds) {
    return res.status(200).json({ reasonCode: 2009, errorMessage: 'Missing Oura credentials' });
  }
  res.status(200).json({
    credentials: { api_base: creds.apiBase, secret_key: creds.secretKey, webhook_secret: creds.webhookSecret },
    accountId: 'oura',
    accountName: 'Oura',
  });
});

// POST /wix/create-transaction — buyer places an order; open an Oura payment, return redirectUrl.
wixRouter.post('/wix/create-transaction', rawBody, async (req, res, next) => {
  try {
    if (!verifyWixDigest(req.body as Buffer, req.header('Digest'))) {
      return res.status(401).json({ reasonCode: 2002, errorMessage: 'Invalid signature' });
    }
    const body = JSON.parse((req.body as Buffer).toString('utf8'));
    const creds = credsFrom(body.merchantCredentials);
    if (!creds) {
      return res.status(200).json({ reasonCode: 2009, errorMessage: 'Missing Oura credentials' });
    }

    const desc = body.order?.description ?? {};
    if (String(desc.currency).toUpperCase() !== 'NPR') {
      return res.status(200).json({ reasonCode: 2003, errorMessage: 'Oura supports NPR only' });
    }
    const amount = parseInt(String(desc.totalAmount), 10); // already minor units (paisa)
    if (!Number.isInteger(amount) || amount <= 0) {
      return res.status(200).json({ reasonCode: 2003, errorMessage: 'Invalid amount' });
    }

    const payment = await createPayment(creds, {
      amount,
      reference: body.wixTransactionId,
      description: desc.items?.[0]?.name ? String(desc.items[0].name) : 'Wix order',
      returnUrl: `${config.APP_URL}/wix/return`,
      metadata: { wixTransactionId: body.wixTransactionId, wixMerchantId: body.wixMerchantId },
      idempotencyKey: body.wixTransactionId,
    });

    store.create({
      ouraPaymentId: payment.id,
      wixTransactionId: body.wixTransactionId,
      wixMerchantId: body.wixMerchantId,
      creds,
      returnUrls: body.order?.returnUrls ?? {},
    });

    res.status(200).json({ pluginTransactionId: payment.id, redirectUrl: payment.checkout_url });
  } catch (e) {
    next(e);
  }
});

// POST /wix/refund-transaction — Oura has no refund API yet; report unsupported.
wixRouter.post('/wix/refund-transaction', rawBody, (req, res) => {
  if (!verifyWixDigest(req.body as Buffer, req.header('Digest'))) {
    return res.status(401).json({ reasonCode: 2002, errorMessage: 'Invalid signature' });
  }
  res.status(200).json({ reasonCode: 3013, errorMessage: 'Refunds are processed manually for Oura' });
});

// GET /wix/return — buyer returns from Oura checkout (UX path).
wixRouter.get('/wix/return', async (req, res, next) => {
  try {
    const q = req.query as unknown as ReturnParams;
    const tx = store.get(q.payment_id);
    if (!tx || !verifyReturnSignature(q, tx.creds.webhookSecret)) {
      return res.status(401).send('Invalid signature');
    }
    await finalize(q.payment_id, q.status === 'succeeded');

    const urls = tx.returnUrls;
    const target = q.status === 'succeeded' ? urls.successUrl : urls.errorUrl;
    if (target) return res.redirect(target);
    return res.status(200).send('Payment processed — you can close this window.');
  } catch (e) {
    next(e);
  }
});

// POST /wix/oura-webhook — authoritative confirmation from Oura.
wixRouter.post('/wix/oura-webhook', rawBody, async (req, res) => {
  const raw = (req.body as Buffer).toString('utf8');
  try {
    const event = JSON.parse(raw) as { type?: string; id?: string; data?: { payment_id?: string } };
    const paymentId = event.data?.payment_id ?? event.id ?? '';
    const tx = store.get(paymentId);
    if (!tx || !verifyWebhookSignature(raw, req.header('X-Oura-Signature') ?? '', tx.creds.webhookSecret)) {
      return res.status(401).send('Invalid signature');
    }
    if (event.type === 'payment.succeeded') {
      await finalize(paymentId, true);
    } else if (event.type === 'payment.failed' || event.type === 'payment.expired') {
      await finalize(paymentId, false);
    }
    res.status(200).send('ok');
  } catch {
    res.status(500).send('error');
  }
});
