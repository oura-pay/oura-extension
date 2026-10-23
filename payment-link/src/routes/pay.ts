import { Router } from 'express';
import { randomUUID } from 'crypto';
import { config } from '../config.js';
import { verifyLink, signRedirect, verifyRedirect } from '../lib/link.js';
import { createPayment, verifyReturnSignature, type ReturnParams } from '../lib/oura.js';

export const payRouter = Router();

// GET /pay?amount=<paisa>&currency=NPR&redirect=<url>&sig=<hex>[&reference=<id>]
// Tamper-proof: amount/currency/redirect are signed. Opens an Oura payment and redirects
// the buyer to the hosted checkout. Embed the link as a button on any site/builder.
payRouter.get('/pay', async (req, res, next) => {
  try {
    const amount = parseInt(String(req.query.amount ?? ''), 10);
    const currency = String(req.query.currency ?? config.OURA_CURRENCY);
    const redirect = String(req.query.redirect ?? '');
    const sig = String(req.query.sig ?? '');

    if (!Number.isInteger(amount) || amount <= 0 || !redirect) {
      return res.status(400).send('Invalid payment link');
    }
    if (!verifyLink(amount, currency, redirect, sig)) {
      return res.status(401).send('Invalid or tampered payment link');
    }

    const reference = String(req.query.reference ?? `link_${randomUUID()}`);
    const rsig = signRedirect(redirect);
    const returnUrl = `${config.APP_URL}/return?redirect=${encodeURIComponent(redirect)}&rsig=${rsig}`;

    const payment = await createPayment({
      amount,
      reference,
      description: 'Oura payment link',
      returnUrl,
      metadata: { source: 'payment-link', redirect },
    });

    res.redirect(payment.checkout_url);
  } catch (e) {
    next(e);
  }
});

// GET /return — buyer returns from Oura. Verify, then bounce to the merchant's redirect URL
// with the (verified) status appended.
payRouter.get('/return', (req, res) => {
  const q = req.query as unknown as ReturnParams & { redirect?: string };
  if (!verifyReturnSignature(q)) {
    return res.status(401).send('Invalid signature');
  }
  const redirect = String((req.query as Record<string, string>).redirect ?? '');
  const rsig = String((req.query as Record<string, string>).rsig ?? '');
  if (redirect) {
    if (!verifyRedirect(redirect, rsig)) {
      return res.status(401).send('Invalid redirect signature');
    }
    const url = new URL(redirect);
    url.searchParams.set('oura_status', q.status);
    url.searchParams.set('oura_payment_id', q.payment_id);
    return res.redirect(url.toString());
  }
  res.status(200).send(`Payment ${q.status}. You can close this window.`);
});
