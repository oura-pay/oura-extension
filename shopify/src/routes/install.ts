import { Router } from 'express';
import { randomBytes } from 'crypto';
import { isValidShop, verifyOAuthHmac, buildInstallUrl, exchangeCodeForToken } from '../lib/shopify.js';
import { store } from '../lib/store.js';

export const installRouter = Router();

// CSRF state for the OAuth round-trip (short-lived, in-memory).
const pendingStates = new Map<string, number>(); // state -> expiry ms
function issueState(): string {
  const state = randomBytes(16).toString('hex');
  pendingStates.set(state, Date.now() + 10 * 60 * 1000);
  return state;
}
function consumeState(state: string): boolean {
  const exp = pendingStates.get(state);
  pendingStates.delete(state);
  return !!exp && exp > Date.now();
}

// GET /shopify/install?shop=foo.myshopify.com — start OAuth.
installRouter.get('/shopify/install', (req, res) => {
  const shop = String(req.query.shop ?? '');
  if (!isValidShop(shop)) return res.status(400).send('Invalid shop domain');
  res.redirect(buildInstallUrl(shop, issueState()));
});

// GET /shopify/auth/callback — OAuth redirect target.
installRouter.get('/shopify/auth/callback', async (req, res, next) => {
  try {
    const query = req.query as Record<string, string>;
    const shop = String(query.shop ?? '');
    if (!isValidShop(shop)) return res.status(400).send('Invalid shop domain');
    if (!verifyOAuthHmac(query)) return res.status(401).send('HMAC validation failed');
    if (!query.state || !consumeState(query.state)) return res.status(401).send('Invalid OAuth state');
    if (!query.code) return res.status(400).send('Missing code');

    const token = await exchangeCodeForToken(shop, query.code);
    store.setShopToken(shop, token);

    // The merchant still configures the Oura payment method in their Shopify checkout settings.
    res.redirect(`https://${shop}/admin/apps`);
  } catch (e) {
    next(e);
  }
});
