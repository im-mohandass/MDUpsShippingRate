/**
 * UPS Rate Processor — Checkout UI Component
 *
 * A Knockout.js-based UI component that integrates into the Magento 2
 * checkout shipping step. It monitors the customer's shipping address
 * for changes and automatically triggers UPS rate estimation.
 *
 * How it works:
 *   1. Subscribes to the checkout's shipping address observable
 *   2. When the address changes (country, postcode, region, city),
 *      triggers the UPS Shipping Service to fetch new rates
 *   3. The rates are displayed via Magento's native shipping method list
 *      (no custom template needed — the carrier model handles this)
 *
 * This component acts as a "bridge" between the checkout UI events
 * and the custom AJAX rate estimation endpoint. It complements (not
 * replaces) Magento's built-in rate estimation by providing additional
 * control over when and how UPS rates are fetched.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */
define([
    'uiComponent',
    'Magento_Checkout/js/model/quote',
    'upsShippingService',
    'ko'
], function (Component, quote, upsShippingService, ko) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'MD_UpsShippingRate/shipping/ups-shipping-rates',
            isLoading: upsShippingService.isLoading,
            rates: upsShippingService.rates
        },

        /**
         * Component initialization
         *
         * Sets up a subscription to the quote's shipping address observable.
         * Whenever the address changes (the customer selects a saved address,
         * enters a new one, or modifies fields), we extract the relevant
         * fields and trigger a UPS rate estimation.
         *
         * @returns {Object} this — for chaining
         */
        initialize: function () {
            this._super();

            var self = this;

            // Subscribe to shipping address changes on the quote
            quote.shippingAddress.subscribe(function (address) {
                if (address) {
                    self._onAddressChange(address);
                }
            });

            return this;
        },

        /**
         * Handle shipping address changes
         *
         * Extracts the minimum required fields from the address object
         * and passes them to the UPS Shipping Service for rate estimation.
         * Only triggers if both country and postcode are present.
         *
         * @param {Object} address - Magento quote shipping address object
         * @private
         */
        _onAddressChange: function (address) {
            var countryId = address.countryId;
            var postcode = address.postcode;

            // Don't estimate without minimum address data
            if (!countryId || !postcode) {
                upsShippingService.clearRates();
                return;
            }

            upsShippingService.estimateRates({
                country_id: countryId,
                postcode: postcode,
                region_id: address.regionId || 0,
                region: address.region || '',
                city: address.city || '',
                street: address.street ? address.street.join(' ') : ''
            });
        }
    });
});
