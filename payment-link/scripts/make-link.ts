import { config } from '../src/config.js';
import { signLink } from '../src/lib/link.js';

// Usage: npm run make-link -- <amountPaisa> <redirectUrl> [currency]
// Prints a signed, tamper-proof pay link to embed as a button on any site.
const [amountArg, redirect, currency = config.OURA_CURRENCY] = process.argv.slice(2);
const amount = parseInt(String(amountArg), 10);

if (!Number.isInteger(amount) || amount <= 0 || !redirect) {
  console.error('Usage: npm run make-link -- <amountPaisa> <redirectUrl> [currency]');
  process.exit(1);
}

const sig = signLink(amount, currency, redirect);
const url = new URL(`${config.APP_URL}/pay`);
url.searchParams.set('amount', String(amount));
url.searchParams.set('currency', currency);
url.searchParams.set('redirect', redirect);
url.searchParams.set('sig', sig);

console.log(url.toString());
