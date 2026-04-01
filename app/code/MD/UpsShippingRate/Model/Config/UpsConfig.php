<?php

/**
 * Centralized UPS Configuration Reader
 *
 * Wraps all ScopeConfigInterface calls for UPS-specific config paths
 * into a single, type-safe service class. This avoids scattering
 * raw config path strings throughout the codebase and provides
 * IDE auto-completion for all configuration values.
 *
 * All config paths follow: carriers/mdupsshipping/<field_id>
 *
 * Usage:
 *   $config->isActive();           // bool
 *   $config->getClientId();        // string (decrypted)
 *   $config->getAllowedMethods();   // string[] e.g. ['01','03','12']
 *   $config->getApiBaseUrl();      // full URL based on sandbox/production mode
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use MD\UpsShippingRate\Model\Config\Source\ApiMode;

class UpsConfig
{
    /**
     * Base config path prefix for all module settings
     */
    private const XML_PATH_PREFIX = 'carriers/mdupsshipping/';

    /**
     * UPS OAuth2 token endpoint (production)
     */
    private const UPS_AUTH_URL_PRODUCTION = 'https://onlinetools.ups.com/security/v1/oauth/token';

    /**
     * UPS OAuth2 token endpoint (sandbox/testing)
     */
    private const UPS_AUTH_URL_SANDBOX = 'https://wwwcie.ups.com/security/v1/oauth/token';

    /**
     * UPS Rating API endpoint (production)
     */
    private const UPS_RATE_URL_PRODUCTION = 'https://onlinetools.ups.com/api/rating/v2409/Rate';

    /**
     * UPS Rating API endpoint (sandbox/testing)
     */
    private const UPS_RATE_URL_SANDBOX = 'https://wwwcie.ups.com/api/rating/v2409/Rate';

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig Magento's scoped configuration reader
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    // ─── General Settings ───────────────────────────────────────

    /**
     * Check if the UPS Shipping carrier is enabled
     *
     * @param int|null $storeId Store ID for scoped config (null = current store)
     * @return bool
     */
    public function isActive(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . 'active',
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }

    /**
     * Get the carrier title displayed on checkout
     *
     * @param int|null $storeId
     * @return string
     */
    public function getTitle(?int $storeId = null): string
    {
        return (string) $this->getValue('title', $storeId);
    }

    /**
     * Get the carrier sort order
     *
     * @param int|null $storeId
     * @return int
     */
    public function getSortOrder(?int $storeId = null): int
    {
        return (int) $this->getValue('sort_order', $storeId);
    }

    /**
     * Whether to show the method with an error message when not applicable
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getShowMethod(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . 'showmethod',
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }

    /**
     * Get the error message shown when the method is not applicable
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSpecificErrorMessage(?int $storeId = null): string
    {
        return (string) $this->getValue('specificerrmsg', $storeId);
    }

    // ─── API Credentials ────────────────────────────────────────

    /**
     * Get UPS OAuth2 Client ID (decrypted automatically by Magento)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getClientId(?int $storeId = null): string
    {
        return (string) $this->getValue('client_id', $storeId);
    }

    /**
     * Get UPS OAuth2 Client Secret (decrypted automatically by Magento)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getClientSecret(?int $storeId = null): string
    {
        return (string) $this->getValue('client_secret', $storeId);
    }

    /**
     * Get UPS Account Number (decrypted automatically by Magento)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAccountNumber(?int $storeId = null): string
    {
        return (string) $this->getValue('account_number', $storeId);
    }

    /**
     * Get the current API mode (sandbox or production)
     *
     * @param int|null $storeId
     * @return string One of ApiMode::MODE_SANDBOX or ApiMode::MODE_PRODUCTION
     */
    public function getApiMode(?int $storeId = null): string
    {
        return (string) $this->getValue('api_mode', $storeId);
    }

    /**
     * Get the UPS OAuth2 token endpoint URL based on the configured API mode
     *
     * @param int|null $storeId
     * @return string Full HTTPS URL to the UPS OAuth2 token endpoint
     */
    public function getAuthUrl(?int $storeId = null): string
    {
        return $this->getApiMode($storeId) === ApiMode::MODE_PRODUCTION
            ? self::UPS_AUTH_URL_PRODUCTION
            : self::UPS_AUTH_URL_SANDBOX;
    }

    /**
     * Get the UPS Rating API endpoint URL based on the configured API mode
     *
     * @param int|null $storeId
     * @return string Full HTTPS URL to the UPS Rating API
     */
    public function getRateApiUrl(?int $storeId = null): string
    {
        return $this->getApiMode($storeId) === ApiMode::MODE_PRODUCTION
            ? self::UPS_RATE_URL_PRODUCTION
            : self::UPS_RATE_URL_SANDBOX;
    }

    // ─── Origin / Shipper Address ───────────────────────────────

    /**
     * Get the complete shipper (origin) address as an associative array
     *
     * @param int|null $storeId
     * @return array{name: string, street: string, city: string, state: string, zip: string, country: string}
     */
    public function getShipperAddress(?int $storeId = null): array
    {
        return [
            'name'    => (string) $this->getValue('shipper_name', $storeId),
            'street'  => (string) $this->getValue('shipper_street', $storeId),
            'city'    => (string) $this->getValue('shipper_city', $storeId),
            'state'   => (string) $this->getValue('shipper_state', $storeId),
            'zip'     => (string) $this->getValue('shipper_zip', $storeId),
            'country' => (string) $this->getValue('shipper_country', $storeId),
        ];
    }

    // ─── Shipping Options ───────────────────────────────────────

    /**
     * Get the list of allowed UPS service codes
     *
     * @param int|null $storeId
     * @return string[] Array of service codes, e.g. ['01', '03', '12']
     */
    public function getAllowedMethods(?int $storeId = null): array
    {
        $methods = (string) $this->getValue('allowed_methods', $storeId);
        return $methods !== '' ? explode(',', $methods) : [];
    }

    /**
     * Get the configured packaging type code
     *
     * @param int|null $storeId
     * @return string UPS packaging type code, e.g. "02"
     */
    public function getPackagingType(?int $storeId = null): string
    {
        return (string) $this->getValue('packaging_type', $storeId);
    }

    /**
     * Get the weight unit (LBS or KGS)
     *
     * @param int|null $storeId
     * @return string "LBS" or "KGS"
     */
    public function getWeightUnit(?int $storeId = null): string
    {
        return (string) $this->getValue('weight_unit', $storeId);
    }

    /**
     * Get the maximum allowed package weight
     *
     * @param int|null $storeId
     * @return float
     */
    public function getMaxWeight(?int $storeId = null): float
    {
        return (float) $this->getValue('max_weight', $storeId);
    }

    /**
     * Whether to request negotiated (discounted) rates from UPS
     *
     * @param int|null $storeId
     * @return bool
     */
    public function useNegotiatedRates(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . 'negotiated_rates',
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }

    /**
     * Whether to include product dimensions in the API request
     *
     * @param int|null $storeId
     * @return bool
     */
    public function includeDimensions(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . 'include_dimensions',
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }

    // ─── Handling Fee ───────────────────────────────────────────

    /**
     * Get the handling fee type: "F" (fixed) or "P" (percent)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getHandlingType(?int $storeId = null): string
    {
        return (string) $this->getValue('handling_type', $storeId);
    }

    /**
     * Get the handling fee amount
     *
     * @param int|null $storeId
     * @return float
     */
    public function getHandlingFee(?int $storeId = null): float
    {
        return (float) $this->getValue('handling_fee', $storeId);
    }

    // ─── Shipping Restrictions ──────────────────────────────────

    /**
     * Get minimum order amount required for UPS methods to be shown
     *
     * @param int|null $storeId
     * @return float
     */
    public function getMinOrderAmount(?int $storeId = null): float
    {
        return (float) $this->getValue('min_order_amount', $storeId);
    }

    // ─── Caching ────────────────────────────────────────────────

    /**
     * Whether rate caching is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isCacheEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . 'enable_cache',
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }

    /**
     * Get the cache TTL (time-to-live) in seconds
     *
     * @param int|null $storeId
     * @return int
     */
    public function getCacheTtl(?int $storeId = null): int
    {
        return (int) $this->getValue('cache_ttl', $storeId);
    }

    // ─── Debug & Fallback ───────────────────────────────────────

    /**
     * Whether debug mode is enabled (logs full API request/response)
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDebugEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . 'debug',
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }

    /**
     * Get the fallback flat rate used when UPS API fails
     *
     * Returns 0.0 if no fallback is configured (meaning UPS hides on failure).
     *
     * @param int|null $storeId
     * @return float
     */
    public function getFallbackRate(?int $storeId = null): float
    {
        return (float) $this->getValue('fallback_rate', $storeId);
    }

    /**
     * Get the method title shown when the fallback rate is used
     *
     * @param int|null $storeId
     * @return string
     */
    public function getFallbackTitle(?int $storeId = null): string
    {
        return (string) $this->getValue('fallback_title', $storeId);
    }

    // ─── Private Helpers ────────────────────────────────────────

    /**
     * Get a scoped config value by field ID
     *
     * @param string   $field   The field ID (appended to the base path prefix)
     * @param int|null $storeId Store ID for scoped lookup
     * @return mixed
     */
    private function getValue(string $field, ?int $storeId = null): mixed
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PREFIX . $field,
            ScopeInterface::SCOPE_WEBSITE,
            $storeId
        );
    }
}
