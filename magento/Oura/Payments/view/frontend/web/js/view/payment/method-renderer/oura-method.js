define([
    'Magento_Checkout/js/view/payment/default',
    'mage/url'
], function (Component, url) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Oura_Payments/payment/oura',
            redirectAfterPlaceOrder: false
        },

        /** After the order is placed, send the buyer to our redirect controller. */
        afterPlaceOrder: function () {
            window.location.replace(url.build('oura/standard/redirect'));
        }
    });
});
