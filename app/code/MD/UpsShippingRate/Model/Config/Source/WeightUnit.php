<?php

/**
 * Weight Unit Source Model
 *
 * Provides the dropdown options for "Weight Unit" in admin config.
 * The selected unit is sent to the UPS Rating API as
 * Package.PackageWeight.UnitOfMeasurement.Code.
 *
 * Important: This must match the weight unit used in your Magento
 * product catalog to ensure accurate rate calculations.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class WeightUnit implements OptionSourceInterface
{
    /**
     * UPS weight unit code for pounds
     */
    public const UNIT_LBS = 'LBS';

    /**
     * UPS weight unit code for kilograms
     */
    public const UNIT_KGS = 'KGS';

    /**
     * Return option array for the Weight Unit select field
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        return [
            [
                'value' => self::UNIT_LBS,
                'label' => __('Pounds (LBS)'),
            ],
            [
                'value' => self::UNIT_KGS,
                'label' => __('Kilograms (KGS)'),
            ],
        ];
    }
}
