<?php

/**
 * UPS Rating API Service Implementation
 *
 * Concrete implementation of UpsRateServiceInterface. Orchestrates the
 * full rate-fetching workflow:
 *
 *   1. Authenticate via UpsAuthService (OAuth2 bearer token)
 *   2. Build the API request payload via RequestBuilder
 *   3. Check cache for a previously stored response (if caching enabled)
 *   4. Send HTTP POST to UPS Rating API with the bearer token
 *   5. Parse the response via ResponseParser
 *   6. Cache the parsed rates for future identical requests
 *   7. Return normalized rate data to the carrier model
 *
 * Error handling strategy:
 *   - On 401 Unauthorized: invalidate the cached token and retry once
 *   - On network/HTTP errors: log the error and return an empty array
 *     (the carrier model will use fallback rates if configured)
 *   - On JSON parse errors: log and return empty array
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Service;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use MD\UpsShippingRate\Api\UpsRateServiceInterface;
use MD\UpsShippingRate\Helper\Data as UpsHelper;
use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\UpsConfig;

class UpsApiService implements UpsRateServiceInterface
{
    /**
     * Cache tag for grouping all UPS rate cache entries
     */
    private const CACHE_TAG = 'MD_UPS_RATE';

    /**
     * Cache key prefix for rate responses
     */
    private const RATE_CACHE_PREFIX = 'md_ups_rate_';

    /**
     * @var UpsConfig Centralized configuration reader
     */
    private UpsConfig $config;

    /**
     * @var UpsAuthService OAuth2 authentication service
     */
    private UpsAuthService $authService;

    /**
     * @var RequestBuilder API request payload builder
     */
    private RequestBuilder $requestBuilder;

    /**
     * @var ResponseParser API response parser
     */
    private ResponseParser $responseParser;

    /**
     * @var CurlFactory Factory for creating cURL HTTP client instances
     */
    private CurlFactory $curlFactory;

    /**
     * @var CacheInterface Magento cache interface for rate caching
     */
    private CacheInterface $cache;

    /**
     * @var SerializerInterface JSON serializer for cache storage
     */
    private SerializerInterface $serializer;

    /**
     * @var UpsHelper Utility helper for cache key generation
     */
    private UpsHelper $helper;

    /**
     * @var Logger Dedicated module logger
     */
    private Logger $logger;

    /**
     * @param UpsConfig           $config          Module configuration
     * @param UpsAuthService      $authService     OAuth2 token provider
     * @param RequestBuilder      $requestBuilder  API payload builder
     * @param ResponseParser      $responseParser  API response parser
     * @param CurlFactory         $curlFactory     HTTP client factory
     * @param CacheInterface      $cache           Magento cache
     * @param SerializerInterface $serializer      JSON serializer
     * @param UpsHelper           $helper          Utility helper
     * @param Logger              $logger          Module logger
     */
    public function __construct(
        UpsConfig $config,
        UpsAuthService $authService,
        RequestBuilder $requestBuilder,
        ResponseParser $responseParser,
        CurlFactory $curlFactory,
        CacheInterface $cache,
        SerializerInterface $serializer,
        UpsHelper $helper,
        Logger $logger
    ) {
        $this->config = $config;
        $this->authService = $authService;
        $this->requestBuilder = $requestBuilder;
        $this->responseParser = $responseParser;
        $this->curlFactory = $curlFactory;
        $this->cache = $cache;
        $this->serializer = $serializer;
        $this->helper = $helper;
        $this->logger = $logger;
    }

    /**
     * {@inheritdoc}
     *
     * Fetches rates for all allowed UPS service codes by making
     * one API call per service code (UPS "Rate" mode). Results
     * are aggregated and returned as a flat array.
     *
     * @param RateRequest $request Magento rate request
     * @return array<int, array{service_code: string, service_name: string, total_charges: float, currency_code: string}>
     */
    public function getRates(RateRequest $request): array
    {
        $storeId = $request->getStoreId() !== null ? (int) $request->getStoreId() : null;
        $allowedMethods = $this->config->getAllowedMethods($storeId);

        // Log rate calculation input fields
        $this->logger->info('UPS Rate Calculation Started', [
            'store_id' => $storeId,
            'allowed_methods' => $allowedMethods,
            'destination' => [
                'country' => $request->getDestCountryId(),
                'state' => $request->getDestRegionCode(),
                'city' => $request->getDestCity(),
                'postcode' => $request->getDestPostcode(),
                'street' => $request->getDestStreet(),
            ],
            'origin' => $this->config->getShipperAddress($storeId),
            'package_info' => [
                'total_weight' => $this->helper->getTotalWeight($request),
                'weight_unit' => $this->config->getWeightUnit($storeId),
                'max_weight_per_package' => $this->config->getMaxWeight($storeId),
                'include_dimensions' => $this->config->includeDimensions($storeId),
                'packaging_type' => $this->config->getPackagingType($storeId),
            ],
            'api_settings' => [
                'use_negotiated_rates' => $this->config->useNegotiatedRates($storeId),
                'cache_enabled' => $this->config->isCacheEnabled($storeId),
                'api_mode' => $this->config->getApiMode($storeId),
            ]
        ]);

        if (empty($allowedMethods)) {
            $this->logger->warning('UPS API: No allowed methods configured.');
            return [];
        }

        $allRates = [];

        foreach ($allowedMethods as $serviceCode) {
            $rates = $this->fetchRateForService($request, trim($serviceCode), $storeId);
            if (!empty($rates)) {
                array_push($allRates, ...$rates);
            }
        }

        $this->logger->debug(
            sprintf('UPS API: Total %d rate(s) fetched for %d service(s).', count($allRates), count($allowedMethods))
        );

        // Final summary log with complete rate calculation details
        $this->logger->info('UPS Rate Calculation Completed', [
            'total_services_requested' => count($allowedMethods),
            'total_rates_returned' => count($allRates),
            'services_with_rates' => array_unique(array_column($allRates, 'service_code')),
            'rate_summary' => array_map(function($rate) {
                return [
                    'service_code' => $rate['service_code'] ?? 'unknown',
                    'service_name' => $rate['service_name'] ?? 'unknown',
                    'total_charges' => $rate['total_charges'] ?? 0,
                    'currency_code' => $rate['currency_code'] ?? 'unknown',
                ];
            }, $allRates),
            'destination_summary' => [
                'country' => $request->getDestCountryId(),
                'postal_code' => $request->getDestPostcode(),
                'state' => $request->getDestRegionCode(),
            ],
            'calculation_context' => [
                'store_id' => $storeId,
                'cache_enabled' => $this->config->isCacheEnabled($storeId),
                'negotiated_rates' => $this->config->useNegotiatedRates($storeId),
                'api_mode' => $this->config->getApiMode($storeId),
            ]
        ]);

        return $allRates;
    }

    /**
     * Fetch the rate for a single UPS service code
     *
     * Checks cache first; on cache miss, calls the UPS API.
     * Handles 401 retry by invalidating the token and retrying once.
     *
     * @param RateRequest $request     Magento rate request
     * @param string      $serviceCode UPS service code (e.g., "03")
     * @param int|null    $storeId     Store ID for scoped config
     * @return array<int, array{service_code: string, service_name: string, total_charges: float, currency_code: string}>
     */
    private function fetchRateForService(RateRequest $request, string $serviceCode, ?int $storeId): array
    {
        // Build the request payload
        $payload = $this->requestBuilder->build($request, $serviceCode, $storeId);

        // Log the API request payload (excluding sensitive data)
        $this->logger->debug('UPS API Request Payload', [
            'service_code' => $serviceCode,
            'request_option' => $payload['RateRequest']['Request']['RequestOption'] ?? null,
            'shipper' => [
                'country' => $payload['RateRequest']['Shipment']['Shipper']['Address']['CountryCode'] ?? null,
                'postal_code' => $payload['RateRequest']['Shipment']['Shipper']['Address']['PostalCode'] ?? null,
            ],
            'ship_to' => [
                'country' => $payload['RateRequest']['Shipment']['ShipTo']['Address']['CountryCode'] ?? null,
                'postal_code' => $payload['RateRequest']['Shipment']['ShipTo']['Address']['PostalCode'] ?? null,
            ],
            'package_count' => count($payload['RateRequest']['Shipment']['Package'] ?? []),
            'negotiated_rates' => isset($payload['RateRequest']['Shipment']['ShipmentRatingOptions']['NegotiatedRatesIndicator']),
        ]);

        // Check cache if enabled
        if ($this->config->isCacheEnabled($storeId)) {
            $cachedRates = $this->loadFromCache($payload, $storeId);
            if ($cachedRates !== null) {
                $this->logger->info('UPS API: Cache hit for service', [
                    'service_code' => $serviceCode,
                    'rates_count' => count($cachedRates)
                ]);
                return $cachedRates;
            }
            $this->logger->debug('UPS API: Cache miss for service', ['service_code' => $serviceCode]);
        }

        // Make the API call
        $response = $this->callApi($payload, $storeId);

        if ($response === null) {
            return [];
        }

        // Parse the response into normalized rate data
        $rates = $this->responseParser->parse($response, $storeId);

        // Log the parsed rates
        $this->logger->info('UPS API Parsed Rates', [
            'service_code' => $serviceCode,
            'rates_count' => count($rates),
            'rates' => array_map(function($rate) {
                return [
                    'service_code' => $rate['service_code'] ?? null,
                    'service_name' => $rate['service_name'] ?? null,
                    'total_charges' => $rate['total_charges'] ?? null,
                    'currency_code' => $rate['currency_code'] ?? null,
                ];
            }, $rates)
        ]);

        // Cache the parsed rates for future identical requests
        if (!empty($rates) && $this->config->isCacheEnabled($storeId)) {
            $this->saveToCache($payload, $rates, $storeId);
            $this->logger->debug('UPS API: Rates cached', [
                'service_code' => $serviceCode,
                'rates_count' => count($rates)
            ]);
        }

        return $rates;
    }

    /**
     * Make the HTTP POST call to the UPS Rating API
     *
     * @param array<string, mixed> $payload  API request payload
     * @param int|null             $storeId  Store ID
     * @param bool                 $isRetry  Whether this is a retry after 401
     * @return array<string, mixed>|null Decoded JSON response or null on failure
     */
    private function callApi(array $payload, ?int $storeId, bool $isRetry = false): ?array
    {
        try {
            $accessToken = $this->authService->getAccessToken($storeId);
            $apiUrl = $this->config->getRateApiUrl($storeId);

            $jsonPayload = json_encode($payload, JSON_THROW_ON_ERROR);

            // Log the outgoing request when debug mode is on
            if ($this->config->isDebugEnabled($storeId)) {
                $this->logger->debug('UPS API Request', [
                    'url'     => $apiUrl,
                    'payload' => $jsonPayload,
                ]);
            }

            /** @var \Magento\Framework\HTTP\Client\Curl $curl */
            $curl = $this->curlFactory->create();
            $curl->addHeader('Authorization', 'Bearer ' . $accessToken);
            $curl->addHeader('Content-Type', 'application/json');
            $curl->addHeader('Accept', 'application/json');
            $curl->addHeader('transId', 'md_ups_' . time());
            $curl->addHeader('transactionSrc', 'MD_UpsShippingRate');

            // Set a reasonable timeout to prevent checkout from hanging
            $curl->setTimeout(30);

            $curl->post($apiUrl, $jsonPayload);

            $statusCode = $curl->getStatus();
            $responseBody = $curl->getBody();

            // Log the response summary and full response when debug mode is on
            $this->logger->info('UPS API Response Received', [
                'status' => $statusCode,
                'response_size' => strlen($responseBody),
                'service_code' => $payload['RateRequest']['Shipment']['Service']['Code'] ?? 'unknown',
            ]);

            if ($this->config->isDebugEnabled($storeId)) {
                $this->logger->debug('UPS API Full Response', [
                    'status'   => $statusCode,
                    'response' => $responseBody,
                ]);
            }

            // Handle 401 Unauthorized: invalidate token and retry once
            if ($statusCode === 401 && !$isRetry) {
                $this->logger->warning('UPS API: Received 401, invalidating token and retrying.');
                $this->authService->invalidateToken($storeId);
                return $this->callApi($payload, $storeId, true);
            }

            if ($statusCode !== 200) {
                $this->logger->error('UPS API: Non-200 response received', [
                    'status' => $statusCode,
                    'response' => $responseBody,
                    'service_code' => $payload['RateRequest']['Shipment']['Service']['Code'] ?? 'unknown',
                    'api_url' => $apiUrl,
                ]);
                return null;
            }

            $decodedResponse = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
            $this->logger->info('UPS API: Successfully parsed response', [
                'service_code' => $payload['RateRequest']['Shipment']['Service']['Code'] ?? 'unknown',
                'response_keys' => array_keys($decodedResponse ?? []),
            ]);
            
            return $decodedResponse;
        } catch (\JsonException $e) {
            $this->logger->error('UPS API: JSON encode/decode error.', ['error' => $e->getMessage()]);
            return null;
        } catch (\RuntimeException $e) {
            $this->logger->error('UPS API: Runtime error.', ['error' => $e->getMessage()]);
            return null;
        } catch (\Exception $e) {
            $this->logger->error('UPS API: Unexpected error.', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Attempt to load cached rates for an identical request payload
     *
     * @param array<string, mixed> $payload  API request payload (used for cache key)
     * @param int|null             $storeId  Store ID
     * @return array<int, array{service_code: string, service_name: string, total_charges: float, currency_code: string}>|null
     */
    private function loadFromCache(array $payload, ?int $storeId): ?array
    {
        $cacheKey = $this->buildCacheKey($payload, $storeId);
        $cached = $this->cache->load($cacheKey);

        if ($cached !== false && $cached !== '') {
            $this->logger->debug('UPS API: Cache hit for key ' . $cacheKey);
            try {
                $rates = $this->serializer->unserialize($cached);
                return is_array($rates) ? $rates : null;
            } catch (\InvalidArgumentException $e) {
                $this->logger->warning('UPS API: Cache data corrupt, ignoring.', ['error' => $e->getMessage()]);
                return null;
            }
        }

        return null;
    }

    /**
     * Save parsed rates to cache for future identical requests
     *
     * @param array<string, mixed> $payload  API request payload (used for cache key)
     * @param array<int, mixed>    $rates    Parsed rate data
     * @param int|null             $storeId  Store ID
     * @return void
     */
    private function saveToCache(array $payload, array $rates, ?int $storeId): void
    {
        $cacheKey = $this->buildCacheKey($payload, $storeId);
        $ttl = $this->config->getCacheTtl($storeId);

        $this->cache->save(
            $this->serializer->serialize($rates),
            $cacheKey,
            [self::CACHE_TAG],
            $ttl
        );

        $this->logger->debug(sprintf('UPS API: Cached rates under key %s for %d seconds.', $cacheKey, $ttl));
    }

    /**
     * Build a deterministic cache key from the request payload
     *
     * @param array<string, mixed> $payload  API request payload
     * @param int|null             $storeId  Store ID
     * @return string Cache key
     */
    private function buildCacheKey(array $payload, ?int $storeId): string
    {
        $params = $payload;
        $params['_store_id'] = $storeId;
        return self::RATE_CACHE_PREFIX . $this->helper->generateCacheKey($params);
    }
}
