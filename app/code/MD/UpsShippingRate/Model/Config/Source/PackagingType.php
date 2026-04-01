<?php

/**
 * UPS Packaging Type Source Model
 *
 * Provides the dropdown options for "Packaging Type" in admin config.
 * The selected packaging type is sent to the UPS Rating API as
 * Package.PackagingType.Code, which affects dimensional weight
 * calculations and available services.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class PackagingType implements OptionSourceInterface
{
    /**
     * UPS packaging type codes
     *
     * @var array<string, string>
     */
    private const PACKAGING_TYPES = [
        '01' => 'UPS Letter',
        '02' => 'Customer Supplied Package',
        '03' => 'Tube',
        '04' => 'PAK',
        '21' => 'UPS Express Box',
        '24' => 'UPS 25KG Box',
        '25' => 'UPS 10KG Box',
        '30' => 'Pallet',
        '2a' => 'Small Express Box',
        '2b' => 'Medium Express Box',
        '2c' => 'Large Express Box',
    ];

    /**
     * Return option array for the Packaging Type select field
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach (self::PACKAGING_TYPES as $code => $label) {
            $options[] = [
                'value' => $code,
                'label' => sprintf('%s (%s)', $label, $code),
            ];
        }
        return $options;
    }
}
