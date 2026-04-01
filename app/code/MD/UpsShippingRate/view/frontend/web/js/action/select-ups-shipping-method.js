/**
 * Select UPS Shipping Method Action
 *
 * Encapsulates the action of selecting a UPS shipping method during checkout.
 * This module is used by the checkout UI when the customer clicks on a
 * specific UPS shipping option (e.g., "UPS Ground", "UPS 2nd Day Air").
 *
 * It updates the quote's shipping method observable, which triggers
 * Magento's checkout to recalculate totals with the selected rate.
 *
 * Usage:
 *   require(['selectUpsMethod'], function(selectUpsMethod) {
 *       selectUpsMethod({ carrier_code: 'mdupsshipping', method_code: '03' });
 *   });
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */
define([
    'Magento_Checkout/js/model/quote'
], function (quote) {
    'use strict';

    /**
     * Select a UPS shipping method on the quote
     *
     * Updates the quote's shippingMethod observable, which causes:
     *   1. The checkout totals to recalculate with the new shipping cost
     *   2. The shipping method radio button to show as selected
     *   3. The "Next" button to become enabled (if it was disabled)
     *
     * @param {Object} shippingMethod - Shipping method object
     * @param {string} shippingMethod.carrier_code - "mdupsshipping"
     * @param {string} shippingMethod.method_code - UPS service code (e.g., "03")
     * @param {number} [shippingMethod.amount] - Shipping cost
     * @param {string} [shippingMethod.method_title] - Display title
     */
    return function (shippingMethod) {
        // Update the quote's shipping method — this triggers totals recalculation
        quote.shippingMethod(shippingMethod);
    };
});
