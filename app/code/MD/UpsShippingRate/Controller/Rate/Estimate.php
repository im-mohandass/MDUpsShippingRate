<?php

/**
 * AJAX Controller: Estimate UPS Shipping Rates
 *
 * Provides a custom AJAX endpoint for the frontend to request
 * UPS shipping rate estimates without going through the full
 * Magento checkout shipping estimation pipeline.
 *
 * Route: POST /mdupsshipping/rate/estimate
 *
 * This controller is useful for:
 *   - Custom frontend components that need rates before checkout
 *   - Product page shipping estimators
 *   - "Estimate Shipping" widgets in the cart sidebar
 *   - Debounced address-change handlers that avoid the heavier
 *     Magento REST API shipping estimation endpoint
 *
 * Request body (JSON):
 *   {
 *       "country_id": "US",
 *       "region_id": 12,
 *       "region": "California",
 *       "postcode": "90210"
 *   }
 *
 * Response (JSON):
 *   {
 *       "success": true,
 *       "rates": [
 *           {"service_code": "03", "service_name": "UPS Ground", "total_charges": 12.50, "currency_code": "USD"},
 *           ...
 *       ]
 *   }
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Controller\Rate;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Quote\Model\Quote\Address\RateRequestFactory;
use MD\UpsShippingRate\Api\UpsRateServiceInterface;
use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\UpsConfig;

class Estimate implements HttpPostActionInterface
{
    /**
     * @var JsonFactory Factory for creating JSON response objects
     */
    private JsonFactory $jsonFactory;

    /**
     * @var RequestInterface HTTP request object
     */
    private RequestInterface $request;

    /**
     * @var CheckoutSession Checkout session to access the current quote
     */
    private CheckoutSession $checkoutSession;

    /**
     * @var RateRequestFactory Factory for creating RateRequest objects
     */
    private RateRequestFactory $rateRequestFactory;

    /**
     * @var UpsRateServiceInterface UPS rate service for fetching rates
     */
    private UpsRateServiceInterface $rateService;

    /**
     * @var UpsConfig Module configuration reader
     */
    private UpsConfig $config;

    /**
     * @var SerializerInterface JSON serializer for parsing request body
     */
    private SerializerInterface $serializer;

    /**
     * @var Logger Dedicated module logger
     */
    private Logger $logger;

    /**
     * @param JsonFactory             $jsonFactory         JSON response factory
     * @param RequestInterface        $request             HTTP request
     * @param CheckoutSession         $checkoutSession     Checkout session
     * @param RateRequestFactory      $rateRequestFactory  Rate request factory
     * @param UpsRateServiceInterface $rateService         UPS rate service
     * @param UpsConfig               $config              Module configuration
     * @param SerializerInterface     $serializer          JSON serializer
     * @param Logger                  $logger              Module logger
     */
    public function __construct(
        JsonFactory $jsonFactory,
        RequestInterface $request,
        CheckoutSession $checkoutSession,
        RateRequestFactory $rateRequestFactory,
        UpsRateServiceInterface $rateService,
        UpsConfig $config,
        SerializerInterface $serializer,
        Logger $logger
    ) {
        $this->jsonFactory = $jsonFactory;
        $this->request = $request;
        $this->checkoutSession = $checkoutSession;
        $this->rateRequestFactory = $rateRequestFactory;
        $this->rateService = $rateService;
        $this->config = $config;
        $this->serializer = $serializer;
        $this->logger = $logger;
    }

    /**
     * Execute the AJAX rate estimation request
     *
     * Validates the request, builds a RateRequest from the provided
     * address data and current quote items, calls the UPS API service,
     * and returns the rates as JSON.
     *
     * @return ResultInterface JSON response with rates or error
     */
    public function execute(): ResultInterface
    {
        /** @var \Magento\Framework\Controller\Result\Json $jsonResult */
        $jsonResult = $this->jsonFactory->create();

        try {
            // Validate that the carrier is enabled
            if (!$this->config->isActive()) {
                return $jsonResult->setData([
                    'success' => false,
                    'message' => 'UPS Shipping Rate is not enabled.',
                    'rates'   => [],
                ]);
            }

            // Parse the JSON request body
            $requestBody = $this->request->getContent();
            $params = $this->serializer->unserialize($requestBody);

            // Validate required fields
            $countryId = $params['country_id'] ?? '';
            $postcode = $params['postcode'] ?? '';

            if (empty($countryId) || empty($postcode)) {
                return $jsonResult->setData([
                    'success' => false,
                    'message' => 'Country and postcode are required.',
                    'rates'   => [],
                ]);
            }

            // Get the current quote from checkout session
            $quote = $this->checkoutSession->getQuote();
            if (!$quote || !$quote->getId()) {
                return $jsonResult->setData([
                    'success' => false,
                    'message' => 'No active quote found.',
                    'rates'   => [],
                ]);
            }

            // Build a RateRequest from the submitted address and quote items
            /** @var \Magento\Quote\Model\Quote\Address\RateRequest $rateRequest */
            $rateRequest = $this->rateRequestFactory->create();
            $rateRequest->setDestCountryId($countryId);
            $rateRequest->setDestRegionId($params['region_id'] ?? 0);
            $rateRequest->setDestRegionCode($params['region'] ?? '');
            $rateRequest->setDestPostcode($postcode);
            $rateRequest->setDestCity($params['city'] ?? '');
            $rateRequest->setDestStreet($params['street'] ?? '');
            $rateRequest->setPackageWeight((float) $quote->getShippingAddress()->getWeight());
            $rateRequest->setAllItems($quote->getAllItems());
            $rateRequest->setStoreId((int) $quote->getStoreId());
            $rateRequest->setBaseSubtotalInclTax((float) $quote->getBaseSubtotalWithDiscount());

            // Fetch rates from UPS API
            $rates = $this->rateService->getRates($rateRequest);

            $this->logger->debug(
                sprintf('AJAX Rate Estimate: Returned %d rate(s) for postcode %s.', count($rates), $postcode)
            );

            return $jsonResult->setData([
                'success' => true,
                'rates'   => $rates,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('AJAX Rate Estimate: Error.', ['error' => $e->getMessage()]);

            return $jsonResult->setData([
                'success' => false,
                'message' => 'Unable to estimate shipping rates. Please try again.',
                'rates'   => [],
            ]);
        }
    }
}
