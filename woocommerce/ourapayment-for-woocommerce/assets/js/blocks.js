/* Registers OuraPayment with the block-based Checkout. No build step: uses the globals WooCommerce provides. */
(function () {
  var settings = window.wc.wcSettings.getSetting('oura_data', {});
  var el = window.wp.element.createElement;
  var decode = window.wp.htmlEntities.decodeEntities;
  var title = decode(settings.title || 'eSewa, Khalti or Fonepay');
  var Content = function () {
    return el('div', null, decode(settings.description || ''));
  };
  window.wc.wcBlocksRegistry.registerPaymentMethod({
    name: 'oura',
    label: el('span', null, title),
    content: el(Content),
    edit: el(Content),
    canMakePayment: function () { return true; },
    ariaLabel: title,
    supports: { features: settings.supports || ['products'] },
  });
})();
