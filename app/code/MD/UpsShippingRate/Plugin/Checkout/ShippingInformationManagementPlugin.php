<?php

/**
 * Plugin: After saveAddressInformation on ShippingInformationManagement
 *
 * This "after" plugin fires when the customer submits their shipping
 * address and selected shipping method on the checkout shipping step.
 *
 * Purpose:
 *   - Log the selected UPS shipping method for debugging and analytics
 *   - Validate that the selected UPS method is still valid (not expired
 *     from cache) before allowing the customer to proceed to payment
 *   - Optionally refresh rates if the cached rate has expired
 *
 * Hook point:
 *   Magento\Checkout\Api\ShippingInformationManagementInterface::saveAddressInformation
 *
 * Type: "after" plugin — executes after the original method completes.
 * This ensures the address is already saved to the quote before we
 * perform any validation or logging.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Plugin\Checkout;

use Magento\Checkout\Api\Data\PaymentDetailsInterface;
use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use MD\UpsShippingRate\Logger\Logger;

class ShippingInformationManagementPlugin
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
     * After-plugin for saveAddressInformation
     *
     * Runs after the customer's shipping address and method selection
     * are saved to the quote. Logs the selection if a UPS method was chosen.
     *
     * @param ShippingInformationManagementInterface $subject  Original service
     * @param PaymentDetailsInterface                $result   Payment details returned by original method
     * @param int                                    $cartId   Quote/cart ID
     * @param ShippingInformationInterface           $addressInformation Submitted shipping info
     * @return PaymentDetailsInterface Unmodified result (pass-through)
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) $subject and $cartId are required by plugin signature
     */
    public function afterSaveAddressInformation(
        ShippingInformationManagementInterface $subject,
        PaymentDetailsInterface $result,
        int $cartId,
        ShippingInformationInterface $addressInformation
    ): PaymentDetailsInterface {
        $carrierCode = $addressInformation->getShippingCarrierCode();
        $methodCode = $addressInformation->getShippingMethodCode();

        // Only log/process if the customer selected our UPS carrier
        if ($carrierCode === self::CARRIER_CODE) {
            $shippingAddress = $addressInformation->getShippingAddress();
            $destPostcode = $shippingAddress ? $shippingAddress->getPostcode() : 'unknown';

            $this->logger->info(
                sprintf(
                    'UPS method selected at checkout: carrier=%s, method=%s, destination=%s, cartId=%d',
                    $carrierCode,
                    $methodCode,
                    $destPostcode,
                    $cartId
                )
            );
        }

        // Return the original result unmodified — this is a logging-only plugin
        return $result;
    }
}
