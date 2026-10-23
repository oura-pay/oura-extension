import express, { Router } from 'express';
import { verifyShopifyHmacBody } from '../lib/shopify.js';
import { store } from '../lib/store.js';

export const webhooksRouter = Router();

// POST /shopify/webhooks — app/uninstalled + the mandatory GDPR compliance webhooks.
webhooksRouter.post('/shopify/webhooks', express.raw({ type: '*/*', limit: '1mb' }), (req, res) => {
  const raw = req.body as Buffer;
  if (!verifyShopifyHmacBody(raw, req.header('X-Shopify-Hmac-Sha256') ?? '')) {
    return res.status(401).send('HMAC validation failed');
  }
  const topic = req.header('X-Shopify-Topic') ?? '';
  const shop = req.header('X-Shopify-Shop-Domain') ?? '';

  // We persist no customer PII — only the shop access token and payment-session mappings.
  if (topic === 'app/uninstalled' || topic === 'shop/redact') {
    store.deleteShop(shop);
  }
  // customers/data_request, customers/redact: nothing to return or erase — acknowledge.
  res.status(200).send('ok');
});
