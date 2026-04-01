<?php

/**
 * Plugin: Around estimateByExtendedAddress on ShippingMethodManagement
 *
 * This "around" plugin intercepts the shipping method estimation call
 * that fires when a customer enters or changes their shipping address
 * on the checkout page.
 *
 * Purpose:
 *   - Add performance logging around the rate estimation process
 *   - Measure the time taken by UPS API calls for monitoring
 *   - Optionally filter or modify the returned shipping methods
 *   - Ensure UPS methods are sorted by price (lowest first)
 *
 * Hook point:
 *   Magento\Quote\Api\ShippingMethodManagementInterface::estimateByExtendedAddress
 *
 * Type: "around" plugin — wraps the original method, allowing us to
 * execute logic both before and after, and to modify the result.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Plugin\Quote;

use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\ShippingMethodInterface;
use Magento\Quote\Api\ShippingMethodManagementInterface;
use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\UpsConfig;

class ShippingMethodManagementPlugin
{
    /**
     * The carrier code to identify UPS methods in the results
     */
    private const CARRIER_CODE = 'mdupsshipping';

    /**
     * @var Logger Dedicated UPS module logger
     */
    private Logger $logger;

    /**
     * @var UpsConfig Module configuration reader
     */
    private UpsConfig $config;

    /**
     * @param Logger    $logger Module logger
     * @param UpsConfig $config Module configuration
     */
    public function __construct(
        Logger $logger,
        UpsConfig $config
    ) {
        $this->logger = $logger;
        $this->config = $config;
    }

    /**
     * Around-plugin for estimateByExtendedAddress
     *
     * Wraps the shipping estimation call to:
     *   1. Log the start time for performance monitoring
     *   2. Execute the original estimation (which triggers collectRates)
     *   3. Sort UPS methods by price (lowest first) for better UX
     *   4. Log the total estimation time and number of methods returned
     *
     * @param ShippingMethodManagementInterface                         $subject  Original service
     * @param callable                                                  $proceed  Original method callable
     * @param int                                                       $cartId   Quote/cart ID
     * @param AddressInterface                                          $address  Shipping address for estimation
     * @return ShippingMethodInterface[] Array of available shipping methods
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) $subject is required by plugin signature
     */
    public function aroundEstimateByExtendedAddress(
        ShippingMethodManagementInterface $subject,
        callable $proceed,
        int $cartId,
        AddressInterface $address
    ): array {
        // Skip all processing if the carrier is not active
        if (!$this->config->isActive()) {
            return $proceed($cartId, $address);
        }

        $startTime = microtime(true);

        $this->logger->debug(
            sprintf(
                'UPS: Estimating shipping methods for cart %d, destination: %s %s %s',
                $cartId,
                $address->getCity() ?? '',
                $address->getRegionCode() ?? '',
                $address->getPostcode() ?? ''
            )
        );

        // Call the original method — this triggers all carriers' collectRates
        /** @var ShippingMethodInterface[] $methods */
        $methods = $proceed($cartId, $address);

        // Sort UPS methods by price (lowest first) for better customer experience
        $methods = $this->sortUpsMethods($methods);

        $elapsedMs = round((microtime(true) - $startTime) * 1000, 2);

        // Count how many UPS methods were returned
        $upsMethodCount = 0;
        foreach ($methods as $method) {
            if ($method->getCarrierCode() === self::CARRIER_CODE) {
                $upsMethodCount++;
            }
        }

        $this->logger->debug(
            sprintf(
                'UPS: Estimation completed in %.2fms — %d UPS method(s) out of %d total.',
                $elapsedMs,
                $upsMethodCount,
                count($methods)
            )
        );

        return $methods;
    }

    /**
     * Sort shipping methods so UPS methods appear ordered by price
     *
     * Non-UPS methods remain in their original order. UPS methods
     * are sorted by price ascending within their carrier group.
     *
     * @param ShippingMethodInterface[] $methods All shipping methods
     * @return ShippingMethodInterface[] Methods with UPS sorted by price
     */
    private function sortUpsMethods(array $methods): array
    {
        // Separate UPS methods from non-UPS methods
        $upsMethods = [];
        $otherMethods = [];

        foreach ($methods as $method) {
            if ($method->getCarrierCode() === self::CARRIER_CODE) {
                $upsMethods[] = $method;
            } else {
                $otherMethods[] = $method;
            }
        }

        // Sort UPS methods by price ascending
        usort($upsMethods, function (ShippingMethodInterface $a, ShippingMethodInterface $b): int {
            return $a->getPriceInclTax() <=> $b->getPriceInclTax();
        });

        // Merge: other methods first, then sorted UPS methods
        return array_merge($otherMethods, $upsMethods);
    }
}
