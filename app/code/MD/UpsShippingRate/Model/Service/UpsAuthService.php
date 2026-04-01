<?php

/**
 * UPS OAuth2 Authentication Service
 *
 * Handles OAuth2 Client Credentials flow to obtain a bearer token
 * from the UPS API. The token is cached in Magento's cache framework
 * to avoid requesting a new token on every rate request.
 *
 * Flow:
 *   1. Check cache for an existing, non-expired token
 *   2. If no cached token, POST to UPS OAuth2 endpoint with
 *      Client ID and Client Secret (Basic Auth header)
 *   3. Parse the access_token from the JSON response
 *   4. Cache the token for (expires_in - 60) seconds as safety margin
 *   5. Return the bearer token string
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Service;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\UpsConfig;

class UpsAuthService
{
    /**
     * Cache key prefix for storing the OAuth2 bearer token
     */
    private const CACHE_KEY = 'md_ups_oauth_token';

    /**
     * Cache tag for grouping all UPS-related cache entries
     */
    private const CACHE_TAG = 'MD_UPS_RATE';

    /**
     * Safety margin (seconds) subtracted from token expiry to avoid edge cases
     */
    private const TOKEN_EXPIRY_BUFFER = 60;

    /**
     * @var UpsConfig Centralized configuration reader
     */
    private UpsConfig $config;

    /**
     * @var CurlFactory Factory for creating cURL HTTP client instances
     */
    private CurlFactory $curlFactory;

    /**
     * @var CacheInterface Magento's unified cache interface
     */
    private CacheInterface $cache;

    /**
     * @var Logger Dedicated UPS module logger
     */
    private Logger $logger;

    /**
     * @param UpsConfig      $config      Module configuration reader
     * @param CurlFactory    $curlFactory cURL client factory for HTTP requests
     * @param CacheInterface $cache       Magento cache for token storage
     * @param Logger         $logger      Module-specific logger
     */
    public function __construct(
        UpsConfig $config,
        CurlFactory $curlFactory,
        CacheInterface $cache,
        Logger $logger
    ) {
        $this->config = $config;
        $this->curlFactory = $curlFactory;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    /**
     * Get a valid OAuth2 bearer token, using cache when available
     *
     * @param int|null $storeId Store ID for scoped credential lookup
     * @return string Bearer token string
     * @throws \RuntimeException If authentication fails
     */
    public function getAccessToken(?int $storeId = null): string
    {
        // Build a store-specific cache key so multi-store setups don't share tokens
        $cacheKey = self::CACHE_KEY . '_' . ($storeId ?? 'default');

        // Attempt to load a cached token first
        $cachedToken = $this->cache->load($cacheKey);
        if ($cachedToken !== false && $cachedToken !== '') {
            $this->logger->debug('UPS Auth: Using cached OAuth2 token.');
            return $cachedToken;
        }

        // No cached token — request a new one from UPS
        return $this->requestNewToken($storeId, $cacheKey);
    }

    /**
     * Invalidate the cached OAuth2 token
     *
     * Call this when you receive a 401 Unauthorized from the UPS API,
     * indicating the token has been revoked or expired prematurely.
     *
     * @param int|null $storeId Store ID for scoped cache key
     * @return void
     */
    public function invalidateToken(?int $storeId = null): void
    {
        $cacheKey = self::CACHE_KEY . '_' . ($storeId ?? 'default');
        $this->cache->remove($cacheKey);
        $this->logger->info('UPS Auth: Cached OAuth2 token invalidated.');
    }

    /**
     * Request a new OAuth2 token from the UPS API
     *
     * Sends a POST request to the UPS OAuth2 token endpoint using
     * HTTP Basic Authentication (Client ID : Client Secret) with
     * grant_type=client_credentials.
     *
     * @param int|null $storeId  Store ID for scoped credential lookup
     * @param string   $cacheKey Cache key for storing the new token
     * @return string Bearer token
     * @throws \RuntimeException If the request fails or response is invalid
     */
    private function requestNewToken(?int $storeId, string $cacheKey): string
    {
        $clientId = $this->config->getClientId($storeId);
        $clientSecret = $this->config->getClientSecret($storeId);
        $authUrl = $this->config->getAuthUrl($storeId);

        // Validate credentials are configured before making the API call
        if (empty($clientId) || empty($clientSecret)) {
            throw new \RuntimeException(
                'UPS API credentials (Client ID / Client Secret) are not configured. '
                . 'Please set them in Stores > Configuration > Sales > Shipping Methods > MD UPS Shipping Rate.'
            );
        }

        $this->logger->debug('UPS Auth: Requesting new OAuth2 token from ' . $authUrl);

        try {
            /** @var \Magento\Framework\HTTP\Client\Curl $curl */
            $curl = $this->curlFactory->create();

            // Set Basic Auth header: base64(client_id:client_secret)
            $curl->setCredentials($clientId, $clientSecret);

            // UPS OAuth2 expects form-encoded POST body
            $curl->addHeader('Content-Type', 'application/x-www-form-urlencoded');
            $curl->addHeader('Accept', 'application/json');

            // POST with grant_type=client_credentials
            $curl->post($authUrl, ['grant_type' => 'client_credentials']);

            $statusCode = $curl->getStatus();
            $responseBody = $curl->getBody();

            if ($statusCode !== 200) {
                $this->logger->error(
                    'UPS Auth: Token request failed.',
                    ['status' => $statusCode, 'response' => $responseBody]
                );
                throw new \RuntimeException(
                    sprintf('UPS OAuth2 token request failed with HTTP %d: %s', $statusCode, $responseBody)
                );
            }

            $responseData = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
            $accessToken = $responseData['access_token'] ?? '';
            $expiresIn = (int) ($responseData['expires_in'] ?? 0);

            if (empty($accessToken)) {
                throw new \RuntimeException('UPS OAuth2 response did not contain an access_token.');
            }

            // Cache the token with a safety buffer to prevent using an expired token
            $cacheTtl = max($expiresIn - self::TOKEN_EXPIRY_BUFFER, 60);
            $this->cache->save(
                $accessToken,
                $cacheKey,
                [self::CACHE_TAG],
                $cacheTtl
            );

            $this->logger->debug(
                sprintf('UPS Auth: New token obtained, cached for %d seconds.', $cacheTtl)
            );

            return $accessToken;
        } catch (\JsonException $e) {
            $this->logger->error('UPS Auth: Failed to parse OAuth2 response JSON.', ['error' => $e->getMessage()]);
            throw new \RuntimeException('Failed to parse UPS OAuth2 response: ' . $e->getMessage(), 0, $e);
        }
    }
}
