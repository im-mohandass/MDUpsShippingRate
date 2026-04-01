<?php

/**
 * UPS Rating API Response Parser
 *
 * Parses the JSON response from the UPS Rating API and extracts
 * the relevant shipping rate data into a normalized format.
 *
 * Handles:
 *   - Successful responses with standard rates
 *   - Successful responses with negotiated rates (preferred if available)
 *   - Error responses and transient failures
 *   - Multiple rated shipments (when using "Shop" request option)
 *
 * The parser also applies the merchant's configured handling fee
 * (fixed or percentage) to each rate before returning.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Service;

use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\Source\ServiceType;
use MD\UpsShippingRate\Model\Config\UpsConfig;

class ResponseParser
{
    /**
     * @var UpsConfig Centralized configuration reader
     */
    private UpsConfig $config;

    /**
     * @var Logger Dedicated UPS module logger
     */
    private Logger $logger;

    /**
     * @param UpsConfig $config Module configuration reader
     * @param Logger    $logger Module-specific logger
     */
    public function __construct(
        UpsConfig $config,
        Logger $logger
    ) {
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Parse the UPS Rating API response into a normalized rate array
     *
     * @param array<string, mixed> $response   Decoded JSON response from UPS API
     * @param int|null             $storeId    Store ID for scoped configuration
     * @return array<int, array{service_code: string, service_name: string, total_charges: float, currency_code: string}>
     */
    public function parse(array $response, ?int $storeId = null): array
    {
        $rates = [];

        // Check for API-level errors in the response
        if (isset($response['response']['errors'])) {
            $this->logger->error('UPS API returned errors.', ['errors' => $response['response']['errors']]);
            return $rates;
        }

        // The rated shipment can be a single object or an array of objects
        $ratedShipment = $response['RateResponse']['RatedShipment'] ?? null;
        if ($ratedShipment === null) {
            $this->logger->warning('UPS API response missing RatedShipment data.');
            return $rates;
        }

        // Normalize: if a single service was requested, UPS returns an object (not array)
        if (isset($ratedShipment['Service'])) {
            $ratedShipment = [$ratedShipment];
        }

        $handlingType = $this->config->getHandlingType($storeId);
        $handlingFee = $this->config->getHandlingFee($storeId);

        foreach ($ratedShipment as $shipment) {
            $serviceCode = $shipment['Service']['Code'] ?? '';
            if (empty($serviceCode)) {
                continue;
            }

            // Prefer negotiated rates if available and configured
            $charges = $this->extractCharges($shipment);

            if ($charges <= 0) {
                $this->logger->warning(
                    sprintf('UPS: Skipping service %s — zero or negative charges.', $serviceCode)
                );
                continue;
            }

            // Apply handling fee (fixed amount or percentage of the rate)
            $finalRate = $this->applyHandlingFee($charges, $handlingType, $handlingFee);

            $rates[] = [
                'service_code'  => $serviceCode,
                'service_name'  => ServiceType::getLabelByCode($serviceCode),
                'total_charges' => round($finalRate, 2),
                'currency_code' => $shipment['TotalCharges']['CurrencyCode'] ?? 'USD',
            ];
        }

        $this->logger->debug(sprintf('UPS: Parsed %d rate(s) from API response.', count($rates)));

        return $rates;
    }

    /**
     * Extract the total charges from a rated shipment
     *
     * If the merchant has negotiated rates enabled and the response
     * includes NegotiatedRateCharges, those are used (typically lower).
     * Otherwise, the standard TotalCharges are used.
     *
     * @param array<string, mixed> $shipment Single rated shipment from UPS response
     * @return float Total monetary charges
     */
    private function extractCharges(array $shipment): float
    {
        // Check for negotiated rates first (discounted pricing)
        $negotiated = $shipment['NegotiatedRateCharges']['TotalCharge']['MonetaryValue'] ?? null;
        if ($negotiated !== null) {
            $this->logger->debug('UPS: Using negotiated rate.');
            return (float) $negotiated;
        }

        // Fall back to standard total charges
        return (float) ($shipment['TotalCharges']['MonetaryValue'] ?? 0);
    }

    /**
     * Apply the merchant's handling fee to the base rate
     *
     * @param float  $baseRate     Original rate from UPS
     * @param string $handlingType "F" for fixed, "P" for percent
     * @param float  $handlingFee  Fee amount (dollars or percentage)
     * @return float Rate with handling fee applied
     */
    private function applyHandlingFee(float $baseRate, string $handlingType, float $handlingFee): float
    {
        if ($handlingFee <= 0) {
            return $baseRate;
        }

        if ($handlingType === 'P') {
            // Percentage: add X% of the base rate
            return $baseRate + ($baseRate * $handlingFee / 100);
        }

        // Fixed: add flat amount
        return $baseRate + $handlingFee;
    }
}
