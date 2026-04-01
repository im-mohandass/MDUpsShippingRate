<?php

/**
 * UPS Shipping Carrier Model
 *
 * The main carrier implementation registered with Magento's shipping framework.
 * Extends AbstractCarrier and implements CarrierInterface, which is the
 * standard pattern for custom shipping carriers in Magento 2.
 *
 * Magento's CarrierFactory instantiates this class when it encounters the
 * carrier code "mdupsshipping" (defined in config.xml as <model>).
 *
 * Responsibilities:
 *   - Validate the rate request (active, country restrictions, min order)
 *   - Delegate to UpsRateServiceInterface for actual API rate fetching
 *   - Convert API rates into Magento RateResult with RateResultMethod objects
 *   - Apply fallback logic when the API is unavailable
 *   - Provide allowed methods for admin multiselect and checkout display
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Carrier;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\ResultFactory;
use MD\UpsShippingRate\Api\UpsRateServiceInterface;
use MD\UpsShippingRate\Logger\Logger;
use MD\UpsShippingRate\Model\Config\Source\ServiceType;
use MD\UpsShippingRate\Model\Config\UpsConfig;
use Psr\Log\LoggerInterface;

class UpsShipping extends AbstractCarrier implements CarrierInterface
{
    /**
     * Unique carrier code used by Magento to identify this shipping method.
     * Must match the XML node name in config.xml: <carriers><mdupsshipping>
     *
     * @var string
     */
    protected $_code = 'mdupsshipping';

    /**
     * @var UpsRateServiceInterface Service contract for fetching UPS rates
     */
    private UpsRateServiceInterface $rateService;

    /**
     * @var UpsConfig Centralized module configuration reader
     */
    private UpsConfig $upsConfig;

    /**
     * @var ResultFactory Factory for creating RateResult containers
     */
    private ResultFactory $rateResultFactory;

    /**
     * @var MethodFactory Factory for creating individual RateResultMethod items
     */
    private MethodFactory $rateMethodFactory;

    /**
     * @var Logger Custom logger for UPS-specific debug/error messages
     */
    private Logger $upsLogger;

    /**
     * @param ScopeConfigInterface    $scopeConfig       Magento scoped config
     * @param ErrorFactory            $rateErrorFactory   Rate error factory
     * @param LoggerInterface         $logger             Default Magento logger
     * @param ResultFactory           $rateResultFactory  Rate result container factory
     * @param MethodFactory           $rateMethodFactory  Rate method factory
     * @param UpsRateServiceInterface $rateService        UPS rate service implementation
     * @param UpsConfig               $upsConfig          Module config reader
     * @param Logger                  $upsLogger          Custom UPS logger
     * @param array<string, mixed>    $data               Additional carrier data
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        ResultFactory $rateResultFactory,
        MethodFactory $rateMethodFactory,
        UpsRateServiceInterface $rateService,
        UpsConfig $upsConfig,
        Logger $upsLogger,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);

        $this->rateResultFactory = $rateResultFactory;
        $this->rateMethodFactory = $rateMethodFactory;
        $this->rateService = $rateService;
        $this->upsConfig = $upsConfig;
        $this->upsLogger = $upsLogger;
    }

    /**
     * Collect shipping rates for the given request
     *
     * This is the main entry point called by Magento's shipping framework
     * during checkout when the customer selects or updates their shipping address.
     *
     * Flow:
     *   1. Validate the request (carrier active, country allowed, min order)
     *   2. Call UpsRateServiceInterface to fetch live rates from UPS API
     *   3. Convert each rate into a Magento RateResultMethod
     *   4. If API fails and fallback is configured, return fallback rate
     *   5. If API fails and no fallback, return error or false
     *
     * @param RateRequest $request Contains destination address, items, weights
     * @return \Magento\Shipping\Model\Rate\Result|false Rate result or false if not applicable
     */
    public function collectRates(RateRequest $request)
    {
        // Guard: Check if the carrier is enabled in admin config
        if (!$this->getConfigFlag('active')) {
            return false;
        }

        // Guard: Validate country restrictions
        if (!$this->isCountryAllowed($request)) {
            $this->upsLogger->debug('UPS Carrier: Destination country not allowed.');
            return false;
        }

        // Guard: Check minimum order amount
        $minAmount = $this->upsConfig->getMinOrderAmount();
        if ($minAmount > 0 && $request->getBaseSubtotalInclTax() < $minAmount) {
            $this->upsLogger->debug(
                sprintf('UPS Carrier: Order subtotal below minimum (%.2f < %.2f).', $request->getBaseSubtotalInclTax(), $minAmount)
            );
            return false;
        }

        /** @var \Magento\Shipping\Model\Rate\Result $result */
        $result = $this->rateResultFactory->create();

        try {
            // Fetch live rates from UPS API
            $rates = $this->rateService->getRates($request);

            if (!empty($rates)) {
                // Convert each API rate into a Magento RateResultMethod
                foreach ($rates as $rate) {
                    $method = $this->createRateMethod($rate);
                    $result->append($method);
                }

                $this->upsLogger->debug(
                    sprintf('UPS Carrier: Added %d shipping method(s) to result.', count($rates))
                );
            } else {
                // No rates returned — try fallback or show error
                $this->handleNoRates($result);
            }
        } catch (\Exception $e) {
            $this->upsLogger->error('UPS Carrier: Exception during rate collection.', [
                'error' => $e->getMessage(),
            ]);
            $this->handleNoRates($result);
        }

        return $result;
    }

    /**
     * Get array of allowed methods for admin configuration and display
     *
     * Returns all configured allowed methods with their labels.
     * Magento uses this to populate the "Allowed Methods" column
     * in the shipping methods grid and for order/invoice displays.
     *
     * @return array<string, string> Service code => service label pairs
     */
    public function getAllowedMethods(): array
    {
        $methods = [];
        $allowedCodes = $this->upsConfig->getAllowedMethods();

        foreach ($allowedCodes as $code) {
            $methods[$code] = ServiceType::getLabelByCode($code);
        }

        return $methods;
    }

    /**
     * Check if tracking is available for this carrier
     *
     * @return bool Always true — UPS provides tracking for all shipments
     */
    public function isTrackingAvailable(): bool
    {
        return true;
    }

    /**
     * Create a Magento RateResultMethod from a parsed UPS rate
     *
     * @param array{service_code: string, service_name: string, total_charges: float, currency_code: string} $rate
     * @return \Magento\Quote\Model\Quote\Address\RateResult\Method
     */
    private function createRateMethod(array $rate): \Magento\Quote\Model\Quote\Address\RateResult\Method
    {
        /** @var \Magento\Quote\Model\Quote\Address\RateResult\Method $method */
        $method = $this->rateMethodFactory->create();

        // Carrier identification
        $method->setCarrier($this->_code);
        $method->setCarrierTitle($this->upsConfig->getTitle());

        // Method identification (unique per service type)
        $method->setMethod($rate['service_code']);
        $method->setMethodTitle($rate['service_name']);

        // Pricing — both cost (merchant's cost) and price (customer-facing)
        // are the same since handling fee is already applied by ResponseParser
        $method->setCost($rate['total_charges']);
        $method->setPrice($rate['total_charges']);

        return $method;
    }

    /**
     * Handle the scenario where no rates were returned from UPS
     *
     * If a fallback rate is configured (> 0), adds a single flat-rate method
     * with the fallback price and title. Otherwise, appends an error message
     * if "Show Method if Not Applicable" is enabled, or does nothing.
     *
     * @param \Magento\Shipping\Model\Rate\Result $result Rate result container
     * @return void
     */
    private function handleNoRates(\Magento\Shipping\Model\Rate\Result $result): void
    {
        $fallbackRate = $this->upsConfig->getFallbackRate();

        if ($fallbackRate > 0) {
            // Create a fallback flat-rate method
            /** @var \Magento\Quote\Model\Quote\Address\RateResult\Method $method */
            $method = $this->rateMethodFactory->create();
            $method->setCarrier($this->_code);
            $method->setCarrierTitle($this->upsConfig->getTitle());
            $method->setMethod('fallback');
            $method->setMethodTitle($this->upsConfig->getFallbackTitle());
            $method->setCost($fallbackRate);
            $method->setPrice($fallbackRate);
            $result->append($method);

            $this->upsLogger->info(
                sprintf('UPS Carrier: Using fallback rate of %.2f.', $fallbackRate)
            );
        } elseif ($this->upsConfig->getShowMethod()) {
            // Show the carrier with an error message instead of hiding it entirely
            $error = $this->_rateErrorFactory->create();
            $error->setCarrier($this->_code);
            $error->setCarrierTitle($this->upsConfig->getTitle());
            $error->setErrorMessage($this->upsConfig->getSpecificErrorMessage());
            $result->append($error);

            $this->upsLogger->info('UPS Carrier: Showing error message (no rates available).');
        }
    }

    /**
     * Check if the destination country is in the allowed list
     *
     * Uses Magento's built-in country filtering:
     *   - sallowspecific=0 → all countries allowed
     *   - sallowspecific=1 → only specificcountry list allowed
     *
     * @param RateRequest $request Rate request with destination country
     * @return bool True if shipping to this country is permitted
     */
    private function isCountryAllowed(RateRequest $request): bool
    {
        $allowSpecific = (int) $this->getConfigData('sallowspecific');

        if ($allowSpecific === 0) {
            return true; // All countries allowed
        }

        $specificCountries = (string) $this->getConfigData('specificcountry');
        $allowedCountries = explode(',', $specificCountries);

        return in_array($request->getDestCountryId(), $allowedCountries, true);
    }
}
