<?php

/**
 * UPS Service Type Source Model
 *
 * Provides the multiselect options for "Allowed Methods" in admin config.
 * Each option maps a UPS service code to its human-readable service name.
 * These codes are sent to the UPS Rating API in the Service.Code field
 * to request rates for specific service levels.
 *
 * Reference: UPS Rating API Documentation — Service Codes
 * @see https://developer.ups.com/api/reference
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ServiceType implements OptionSourceInterface
{
    /**
     * UPS service code to label mapping
     *
     * These are the most common US-origin domestic and international services.
     * The codes are defined by UPS and must match the API specification exactly.
     *
     * @var array<string, string>
     */
    private const SERVICE_CODES = [
        '01' => 'UPS Next Day Air',
        '02' => 'UPS 2nd Day Air',
        '03' => 'UPS Ground',
        '07' => 'UPS Worldwide Express',
        '08' => 'UPS Worldwide Expedited',
        '11' => 'UPS Standard',
        '12' => 'UPS 3 Day Select',
        '13' => 'UPS Next Day Air Saver',
        '14' => 'UPS Next Day Air Early',
        '54' => 'UPS Worldwide Express Plus',
        '59' => 'UPS 2nd Day Air A.M.',
        '65' => 'UPS Worldwide Saver',
        '82' => 'UPS Today Standard',
        '83' => 'UPS Today Dedicated Courier',
        '84' => 'UPS Today Intercity',
        '85' => 'UPS Today Express',
        '86' => 'UPS Today Express Saver',
        '96' => 'UPS Worldwide Express Freight',
    ];

    /**
     * Return option array for the Allowed Methods multiselect field
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach (self::SERVICE_CODES as $code => $label) {
            $options[] = [
                'value' => $code,
                'label' => sprintf('%s (%s)', $label, $code),
            ];
        }
        return $options;
    }

    /**
     * Get the human-readable label for a given UPS service code
     *
     * Used by the carrier model to set the method_title on rate results.
     *
     * @param string $code UPS service code (e.g., "03")
     * @return string Service label or "UPS Service {code}" if unknown
     */
    public static function getLabelByCode(string $code): string
    {
        return self::SERVICE_CODES[$code] ?? sprintf('UPS Service %s', $code);
    }
}
