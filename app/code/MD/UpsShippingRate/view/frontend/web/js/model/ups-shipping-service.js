/**
 * UPS Shipping Service Model
 *
 * Provides a reusable JavaScript service for fetching UPS shipping rates
 * via the custom AJAX endpoint: POST /mdupsshipping/rate/estimate
 *
 * Features:
 *   - Debounced requests to avoid API flooding during fast address typing
 *   - Loading state observable for UI spinner integration
 *   - Error handling with user-friendly messages
 *   - Knockout observables for reactive UI binding
 *
 * Usage in other JS components:
 *   require(['upsShippingService'], function(upsService) {
 *       upsService.estimateRates({ country_id: 'US', postcode: '90210' });
 *       // Observe: upsService.rates(), upsService.isLoading()
 *   });
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */
define([
    'ko',
    'mage/storage',
    'mage/url',
    'Magento_Checkout/js/model/error-processor'
], function (ko, storage, urlBuilder, errorProcessor) {
    'use strict';

    /**
     * Observable array of UPS rate objects returned from the API.
     * Each rate object: { service_code, service_name, total_charges, currency_code }
     */
    var rates = ko.observableArray([]);

    /**
     * Observable boolean indicating if a rate estimation request is in flight.
     * Used to show/hide loading spinners in the checkout UI.
     */
    var isLoading = ko.observable(false);

    /**
     * Debounce timer ID — prevents rapid-fire API calls when the
     * customer is typing an address quickly.
     */
    var debounceTimer = null;

    /**
     * Debounce delay in milliseconds.
     * 500ms provides a good balance between responsiveness and API efficiency.
     */
    var DEBOUNCE_DELAY = 500;

    return {
        rates: rates,
        isLoading: isLoading,

        /**
         * Estimate UPS shipping rates for the given address parameters.
         *
         * Debounces the actual API call by DEBOUNCE_DELAY ms. If called again
         * within that window, the previous call is canceled.
         *
         * @param {Object} addressData - Address parameters
         * @param {string} addressData.country_id - ISO country code (e.g., "US")
         * @param {string} addressData.postcode - ZIP/postal code
         * @param {string} [addressData.region] - State/province name
         * @param {number} [addressData.region_id] - Magento region ID
         * @param {string} [addressData.city] - City name
         */
        estimateRates: function (addressData) {
            var self = this;

            // Clear any pending debounced request
            if (debounceTimer) {
                clearTimeout(debounceTimer);
            }

            // Validate minimum required fields before sending request
            if (!addressData.country_id || !addressData.postcode) {
                return;
            }

            // Debounce: wait DEBOUNCE_DELAY ms before actually sending the request
            debounceTimer = setTimeout(function () {
                self._doEstimate(addressData);
            }, DEBOUNCE_DELAY);
        },

        /**
         * Internal method: Perform the actual AJAX rate estimation call.
         *
         * @param {Object} addressData - Validated address parameters
         * @private
         */
        _doEstimate: function (addressData) {
            var self = this;

            isLoading(true);
            rates([]);

            var serviceUrl = urlBuilder.build('mdupsshipping/rate/estimate');

            // POST the address data as JSON to our custom controller
            storage.post(
                serviceUrl,
                JSON.stringify(addressData),
                true, // global message handling
                'application/json'
            ).done(function (response) {
                if (response.success && response.rates) {
                    rates(response.rates);
                } else {
                    // API returned a non-success response
                    rates([]);
                }
            }).fail(function (response) {
                // Network or server error — clear rates and let Magento's
                // error processor show an appropriate message
                rates([]);
                errorProcessor.process(response);
            }).always(function () {
                isLoading(false);
            });
        },

        /**
         * Clear all cached rates and reset the loading state.
         * Call this when the address changes significantly or the cart is modified.
         */
        clearRates: function () {
            if (debounceTimer) {
                clearTimeout(debounceTimer);
            }
            rates([]);
            isLoading(false);
        }
    };
});
