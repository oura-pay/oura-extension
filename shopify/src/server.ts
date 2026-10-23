import { config } from './config.js';
import { createApp } from './app.js';
import { loadStore } from './lib/store.js';

loadStore();
createApp().listen(config.PORT, () => {
  console.log(`oura-shopify listening on :${config.PORT}`);
});
