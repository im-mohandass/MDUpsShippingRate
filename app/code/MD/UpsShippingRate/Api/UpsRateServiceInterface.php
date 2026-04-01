<?php

/**
 * UPS Rate Service Contract (Interface)
 *
 * Defines the public API for fetching UPS shipping rates.
 * This interface follows Magento's Service Contract design pattern,
 * allowing the implementation to be swapped via di.xml preference
 * without affecting dependent classes.
 *
 * Any class that needs UPS rates should depend on this interface
 * (not the concrete UpsApiService) for proper decoupling and testability.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 * @api
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Api;

use Magento\Quote\Model\Quote\Address\RateRequest;

interface UpsRateServiceInterface
{
    /**
     * Fetch shipping rates from UPS for the given rate request
     *
     * Accepts Magento's standard RateRequest object (populated with
     * destination address, package weight, items, etc.) and returns
     * an array of available shipping methods with their rates.
     *
     * Each element in the returned array has the structure:
     *   [
     *       'service_code'  => '03',          // UPS service code
     *       'service_name'  => 'UPS Ground',  // Human-readable label
     *       'total_charges' => 12.50,          // Rate in base currency
     *       'currency_code' => 'USD',          // ISO 4217 currency code
     *   ]
     *
     * Returns an empty array if:
     *   - The API call fails and no fallback is configured
     *   - No allowed methods are returned by UPS
     *   - Authentication fails
     *
     * @param RateRequest $request Magento rate request with destination/items
     * @return array<int, array{service_code: string, service_name: string, total_charges: float, currency_code: string}>
     */
    public function getRates(RateRequest $request): array;
}
