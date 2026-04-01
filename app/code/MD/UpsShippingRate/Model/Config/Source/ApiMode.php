<?php

/**
 * API Mode Source Model
 *
 * Provides the dropdown options for the "API Mode" admin configuration field.
 * Sandbox mode points to UPS's testing endpoints; Production mode points to
 * the live UPS API. Always use Sandbox during development to avoid real charges.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ApiMode implements OptionSourceInterface
{
    /**
     * UPS Sandbox API base URL for testing/development
     */
    public const MODE_SANDBOX = 'sandbox';

    /**
     * UPS Production API base URL for live stores
     */
    public const MODE_PRODUCTION = 'production';

    /**
     * Return option array for the API Mode select field
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        return [
            [
                'value' => self::MODE_SANDBOX,
                'label' => __('Sandbox (Testing)'),
            ],
            [
                'value' => self::MODE_PRODUCTION,
                'label' => __('Production (Live)'),
            ],
        ];
    }
}
