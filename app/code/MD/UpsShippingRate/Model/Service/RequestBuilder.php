<?php

/**
 * UPS Rating API Request Builder
 *
 * Constructs the JSON payload for the UPS Rating API v2409.
 * Translates Magento's RateRequest object (with cart items, destination
 * address, weights) into the UPS-specific JSON structure.
 *
 * The payload structure follows the UPS Rating API specification:
 * @see https://developer.ups.com/api/reference/rating/business-rules
 *
 * Key responsibilities:
 *   - Build shipper address from admin config
 *   - Build ship-to address from the customer's shipping address
 *   - Build package list with weight and optional dimensions
 *   - Include negotiated rates indicator if configured
 *   - Split heavy orders into multiple packages
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Service;

use Magento\Quote\Model\Quote\Address\RateRequest;
use MD\UpsShippingRate\Helper\Data as UpsHelper;
use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\UpsConfig;

class RequestBuilder
{
    /**
     * @var UpsConfig Centralized configuration reader
     */
    private UpsConfig $config;

    /**
     * @var UpsHelper Utility helper for weight normalization and package splitting
     */
    private UpsHelper $helper;

    /**
     * @var Logger Module logger
     */
    private Logger $logger;

    /**
     * @param UpsConfig $config Module configuration reader
     * @param UpsHelper $helper Data helper for utility operations
     * @param Logger $logger Module logger
     */
    public function __construct(
        UpsConfig $config,
        UpsHelper $helper,
        Logger $logger
    ) {
        $this->config = $config;
        $this->helper = $helper;
        $this->logger = $logger;
    }

    /**
     * Build the full UPS Rating API request payload
     *
     * Constructs the nested JSON structure required by the UPS Rating API.
     * The top-level structure is:
     *   { "RateRequest": { "Request": {...}, "Shipment": {...} } }
     *
     * @param RateRequest $request     Magento rate request with destination and items
     * @param string      $serviceCode UPS service code (e.g., "03" for Ground)
     * @param int|null    $storeId     Store ID for scoped configuration
     * @return array<string, mixed> Complete API request payload
     */
    public function build(RateRequest $request, string $serviceCode, ?int $storeId = null): array
    {
        $shipperAddress = $this->config->getShipperAddress($storeId);

        $payload = [
            'RateRequest' => [
                'Request' => [
                    // "Rate" returns rates for the specified service only;
                    // "Shop" would return rates for all available services
                    'RequestOption' => 'Rate',
                    'TransactionReference' => [
                        'CustomerContext' => 'MD_UpsShippingRate_' . time(),
                    ],
                ],
                'Shipment' => [
                    // Shipper info — uses the origin address from admin config
                    'Shipper' => $this->buildShipperNode($shipperAddress),

                    // ShipTo — the customer's selected shipping address
                    'ShipTo' => $this->buildShipToNode($request),

                    // ShipFrom — usually same as Shipper for single-warehouse setups
                    'ShipFrom' => $this->buildShipFromNode($shipperAddress),

                    // Service — which UPS service to get a rate for
                    'Service' => [
                        'Code' => $serviceCode,
                    ],

                    // Package(s) — split by max weight if necessary
                    'Package' => $this->buildPackageNodes($request, $storeId),
                ],
            ],
        ];

        // Add negotiated rates indicator if the merchant has a UPS account with negotiated pricing
        if ($this->config->useNegotiatedRates($storeId)) {
            $accountNumber = $this->config->getAccountNumber($storeId);
            $payload['RateRequest']['Shipment']['ShipmentRatingOptions'] = [
                'NegotiatedRatesIndicator' => '',
            ];
            // Account number is required for negotiated rates
            $payload['RateRequest']['Shipment']['Shipper']['ShipperNumber'] = $accountNumber;
        }

        return $payload;
    }

    /**
     * Build the Shipper node from admin-configured origin address
     *
     * @param array{name: string, street: string, city: string, state: string, zip: string, country: string} $address
     * @return array<string, mixed>
     */
    private function buildShipperNode(array $address): array
    {
        return [
            'Name' => $address['name'],
            'Address' => [
                'AddressLine' => [$address['street']],
                'City' => $address['city'],
                'StateProvinceCode' => $address['state'],
                'PostalCode' => $address['zip'],
                'CountryCode' => $address['country'],
            ],
        ];
    }

    /**
     * Build the ShipTo node from the customer's shipping address in the rate request
     *
     * @param RateRequest $request Magento rate request
     * @return array<string, mixed>
     */
    private function buildShipToNode(RateRequest $request): array
    {
        return [
            'Name' => 'Customer',
            'Address' => [
                'AddressLine' => [$request->getDestStreet() ?? ''],
                'City' => $request->getDestCity() ?? '',
                'StateProvinceCode' => $request->getDestRegionCode() ?? '',
                'PostalCode' => $request->getDestPostcode() ?? '',
                'CountryCode' => $request->getDestCountryId() ?? 'US',
            ],
        ];
    }

    /**
     * Build the ShipFrom node (warehouse origin, usually same as Shipper)
     *
     * @param array{name: string, street: string, city: string, state: string, zip: string, country: string} $address
     * @return array<string, mixed>
     */
    private function buildShipFromNode(array $address): array
    {
        return [
            'Name' => $address['name'],
            'Address' => [
                'AddressLine' => [$address['street']],
                'City' => $address['city'],
                'StateProvinceCode' => $address['state'],
                'PostalCode' => $address['zip'],
                'CountryCode' => $address['country'],
            ],
        ];
    }

    /**
     * Build package node(s) from the rate request items
     *
     * If the total weight exceeds the configured maximum per package,
     * the items are split into multiple packages using the helper's
     * bin-packing algorithm.
     *
     * Each package includes:
     *   - PackagingType code from admin config
     *   - PackageWeight with unit of measurement
     *   - Dimensions (optional, if "Include Dimensions" is enabled)
     *
     * @param RateRequest $request Magento rate request
     * @param int|null    $storeId Store ID for scoped config
     * @return array<int, array<string, mixed>> Array of UPS Package nodes
     */
    private function buildPackageNodes(RateRequest $request, ?int $storeId = null): array
    {
        $packagingType = $this->config->getPackagingType($storeId);
        $weightUnit = $this->config->getWeightUnit($storeId);
        $maxWeight = $this->config->getMaxWeight($storeId);
        $includeDimensions = $this->config->includeDimensions($storeId);

        // Collect all items with their weights for package splitting
        $items = [];
        $totalItems = 0;
        if ($request->getAllItems()) {
            foreach ($request->getAllItems() as $item) {
                // Skip child items of configurables (parent already has weight)
                if ($item->getParentItem()) {
                    continue;
                }

                $itemWeight = (float) $item->getWeight();
                $itemQty = (int) $item->getQty();
                $totalItems += $itemQty;
                
                $items[] = [
                    'weight' => $itemWeight,
                    'qty'    => $itemQty,
                    'product' => $item->getProduct(),
                    'sku' => $item->getSku(),
                    'name' => $item->getName(),
                ];
            }
        }

        // Log item collection details
        $this->logger->debug('UPS Package Building: Items Collected', [
            'total_items_count' => $totalItems,
            'unique_products' => count($items),
            'items_detail' => array_map(function($item) {
                return [
                    'sku' => $item['sku'] ?? 'unknown',
                    'name' => $item['name'] ?? 'unknown',
                    'weight' => $item['weight'],
                    'qty' => $item['qty'],
                ];
            }, $items),
            'max_weight_per_package' => $maxWeight,
            'weight_unit' => $weightUnit,
        ]);

        // Split items into packages that respect the max weight limit
        $packages = $this->helper->splitIntoPackages($items, $maxWeight);

        // If no items found, create a single package with the request's total weight
        if (empty($packages)) {
            $packages = [
                ['weight' => $this->helper->normalizeWeight((float) $request->getPackageWeight()), 'items' => []],
            ];
        }

        $this->logger->info('UPS Package Building: Packages Created', [
            'package_count' => count($packages),
            'packages_detail' => array_map(function($package, $index) {
                return [
                    'package_index' => $index + 1,
                    'weight' => $package['weight'],
                    'item_count' => count($package['items'] ?? []),
                ];
            }, $packages, array_keys($packages)),
        ]);

        // Convert each package into a UPS API Package node
        $packageNodes = [];
        foreach ($packages as $packageIndex => $package) {
            $node = [
                'PackagingType' => [
                    'Code' => $packagingType,
                ],
                'PackageWeight' => [
                    'UnitOfMeasurement' => [
                        'Code' => $weightUnit,
                    ],
                    'Weight' => $this->helper->formatRate($package['weight']),
                ],
            ];

            // Optionally include dimensions for dimensional weight pricing
            if ($includeDimensions && !empty($package['items'])) {
                $dimensions = $this->calculatePackageDimensions($package['items']);
                $node['Dimensions'] = [
                    'UnitOfMeasurement' => [
                        'Code' => 'IN', // Inches
                    ],
                    'Length' => $this->helper->formatRate($dimensions['length']),
                    'Width'  => $this->helper->formatRate($dimensions['width']),
                    'Height' => $this->helper->formatRate($dimensions['height']),
                ];
                
                $this->logger->debug('UPS Package Building: Dimensions Added', [
                    'package_index' => $packageIndex + 1,
                    'dimensions' => $dimensions,
                    'item_count' => count($package['items']),
                ]);
            }

            $packageNodes[] = $node;
        }

        $this->logger->debug('UPS Package Building: Final Package Nodes', [
            'total_packages' => count($packageNodes),
            'package_types' => array_map(function($node) {
                return [
                    'packaging_type' => $node['PackagingType']['Code'] ?? 'unknown',
                    'weight' => $node['PackageWeight']['Weight'] ?? 'unknown',
                    'weight_unit' => $node['PackageWeight']['UnitOfMeasurement']['Code'] ?? 'unknown',
                    'has_dimensions' => isset($node['Dimensions']),
                ];
            }, $packageNodes),
        ]);

        return $packageNodes;
    }

    /**
     * Calculate aggregate dimensions for a package of multiple items
     *
     * Uses a simple heuristic: takes the maximum length and width
     * across all items, and sums heights (stacking assumption).
     *
     * @param array<int, array{product?: mixed}> $items Items in this package
     * @return array{length: float, width: float, height: float}
     */
    private function calculatePackageDimensions(array $items): array
    {
        $maxLength = 1.0;
        $maxWidth = 1.0;
        $totalHeight = 0.0;

        foreach ($items as $item) {
            if (!isset($item['product'])) {
                continue;
            }

            $dims = $this->helper->getProductDimensions($item['product']);
            $maxLength = max($maxLength, $dims['length']);
            $maxWidth = max($maxWidth, $dims['width']);
            $totalHeight += $dims['height'];
        }

        return [
            'length' => $maxLength,
            'width'  => $maxWidth,
            'height' => max($totalHeight, 1.0), // Minimum 1 inch
        ];
    }
}
