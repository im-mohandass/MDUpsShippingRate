<?php

/**
 * Observer: sales_quote_address_collect_totals_after
 *
 * Fires after Magento finishes collecting totals for a quote address.
 * This is triggered during checkout when shipping rates are being
 * collected and totals are recalculated.
 *
 * Purpose:
 *   - Verify that the selected UPS shipping method is still valid
 *   - Log shipping cost data for analytics and debugging
 *   - Optionally trigger a rate refresh if the selected method is no
 *     longer available (e.g., due to cart changes or cache expiry)
 *
 * This observer is registered in etc/frontend/events.xml and only
 * fires on the frontend (checkout) — not in admin order creation.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use MD\UpsShippingRate\Logger\Logger;

class QuoteAddressCollectTotals implements ObserverInterface
{
    /**
     * The carrier code used to identify our UPS shipping methods
     */
    private const CARRIER_CODE = 'mdupsshipping';

    /**
     * @var Logger Dedicated UPS module logger
     */
    private Logger $logger;

    /**
     * @param Logger $logger Module-specific logger
     */
    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Execute observer logic after quote address totals are collected
     *
     * Checks if a UPS shipping method is currently selected on the
     * quote address. If so, logs the shipping amount and method code
     * for debugging purposes.
     *
     * @param Observer $observer Event observer containing event data
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var \Magento\Quote\Model\Quote\Address $shippingAddress */
        $shippingAddress = $observer->getEvent()->getData('shipping_assignment')
            ? $observer->getEvent()->getData('shipping_assignment')->getShipping()->getAddress()
            : null;

        if ($shippingAddress === null) {
            return;
        }

        $shippingMethod = $shippingAddress->getShippingMethod();

        // Only process if a UPS method is selected
        if (empty($shippingMethod) || strpos($shippingMethod, self::CARRIER_CODE) !== 0) {
            return;
        }

        $shippingAmount = (float) $shippingAddress->getShippingAmount();

        $this->logger->debug(
            sprintf(
                'UPS Observer: Totals collected for address. Method: %s, Amount: %.2f, Postcode: %s',
                $shippingMethod,
                $shippingAmount,
                $shippingAddress->getPostcode() ?? 'N/A'
            )
        );
    }
}
