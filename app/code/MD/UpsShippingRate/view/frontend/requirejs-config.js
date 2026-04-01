/**
 * RequireJS Configuration for MD UPS Shipping Rate Module
 *
 * Maps custom JavaScript module aliases to their file paths.
 * This allows other JS components to reference our modules using
 * short aliases instead of full paths.
 *
 * Aliases registered:
 *   - 'upsShippingService'   → AJAX service model for API calls
 *   - 'selectUpsMethod'      → Action to select a UPS shipping method
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */
var config = {
    map: {
        '*': {
            'upsShippingService': 'MD_UpsShippingRate/js/model/ups-shipping-service',
            'selectUpsMethod': 'MD_UpsShippingRate/js/action/select-ups-shipping-method'
        }
    }
};
