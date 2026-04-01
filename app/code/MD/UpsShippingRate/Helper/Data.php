<?php

/**
 * General-Purpose Helper for UPS Shipping Rate Module
 *
 * Provides utility methods used across multiple classes in the module:
 *   - Weight rounding and validation
 *   - Dimension extraction from product attributes
 *   - Package splitting when items exceed max weight
 *   - Cache key generation for rate lookups
 *   - String/data formatting helpers
 *
 * This helper is intentionally stateless — all methods receive
 * their data via parameters and return results without side effects.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;

class Data extends AbstractHelper
{
    /**
     * Minimum weight sent to UPS API to avoid zero-weight errors
     */
    private const MIN_WEIGHT = 0.1;

    /**
     * Default dimension (inches) used when product has no dimension attributes
     */
    private const DEFAULT_DIMENSION = 1.0;

    /**
     * @param Context $context Magento helper context (provides scopeConfig, etc.)
     */
    public function __construct(Context $context)
    {
        parent::__construct($context);
    }

    /**
     * Round a weight value to 1 decimal place, enforcing a minimum
     *
     * UPS requires weight > 0. If a product has weight=0 or is missing weight,
     * we clamp to MIN_WEIGHT (0.1 lbs/kgs) to prevent API errors.
     *
     * @param float $weight Raw weight from the product or cart
     * @return float Rounded weight, at least MIN_WEIGHT
     */
    public function normalizeWeight(float $weight): float
    {
        $rounded = round($weight, 1);
        return max($rounded, self::MIN_WEIGHT);
    }

    /**
     * Extract product dimensions (length, width, height) from custom attributes
     *
     * Looks for attributes named: md_length, md_width, md_height.
     * Falls back to DEFAULT_DIMENSION if any attribute is missing or zero.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array{length: float, width: float, height: float}
     */
    public function getProductDimensions($product): array
    {
        return [
            'length' => $this->getDimensionValue($product, 'md_length'),
            'width'  => $this->getDimensionValue($product, 'md_width'),
            'height' => $this->getDimensionValue($product, 'md_height'),
        ];
    }

    /**
     * Split items into packages that don't exceed the max weight
     *
     * Implements a simple bin-packing algorithm: iterates through items
     * and starts a new package whenever adding the next item would exceed
     * the maximum allowed package weight.
     *
     * Each package in the result contains:
     *   - 'weight' => total weight of items in that package
     *   - 'items'  => array of original item data
     *
     * @param array<int, array{weight: float, qty: int}> $items    Cart items with weight and qty
     * @param float                                       $maxWeight Maximum weight per package
     * @return array<int, array{weight: float, items: array}> Array of packages
     */
    public function splitIntoPackages(array $items, float $maxWeight): array
    {
        $packages = [];
        $currentPackage = ['weight' => 0.0, 'items' => []];

        foreach ($items as $item) {
            // Expand by quantity: each unit is treated as a separate packable item
            $unitWeight = $this->normalizeWeight((float) $item['weight']);

            for ($i = 0; $i < (int) $item['qty']; $i++) {
                // If adding this unit would exceed max, seal the current package
                if ($currentPackage['weight'] + $unitWeight > $maxWeight
                    && count($currentPackage['items']) > 0
                ) {
                    $packages[] = $currentPackage;
                    $currentPackage = ['weight' => 0.0, 'items' => []];
                }

                $currentPackage['weight'] += $unitWeight;
                $currentPackage['items'][] = $item;
            }
        }

        // Don't forget the last (possibly partial) package
        if (count($currentPackage['items']) > 0) {
            $packages[] = $currentPackage;
        }

        return $packages;
    }

    /**
     * Generate a unique cache key for a rate request
     *
     * The key is a SHA-256 hash of the serialized request parameters,
     * ensuring that identical origin + destination + items produce
     * the same cache key regardless of parameter ordering.
     *
     * @param array<string, mixed> $params Rate request parameters
     * @return string 64-character hex hash
     */
    public function generateCacheKey(array $params): string
    {
        // Sort keys to ensure consistent hashing regardless of insertion order
        ksort($params);
        return hash('sha256', json_encode($params, JSON_THROW_ON_ERROR));
    }

    /**
     * Format a monetary value for display (2 decimal places)
     *
     * @param float $amount
     * @return string Formatted amount, e.g. "12.50"
     */
    public function formatRate(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /**
     * Extract a single dimension value from a product attribute
     *
     * @param \Magento\Catalog\Model\Product $product       Product model
     * @param string                         $attributeCode Attribute code (e.g., 'md_length')
     * @return float Dimension value or DEFAULT_DIMENSION if not set
     */
    private function getDimensionValue($product, string $attributeCode): float
    {
        $value = (float) $product->getData($attributeCode);
        return $value > 0 ? round($value, 1) : self::DEFAULT_DIMENSION;
    }
}
