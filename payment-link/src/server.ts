import { config } from './config.js';
import { createApp } from './app.js';

createApp().listen(config.PORT, () => {
  console.log(`oura-payment-link listening on :${config.PORT}`);
});
