<?php

/**
 * MD UPS Shipping Rate Module Registration
 *
 * Registers the MD_UpsShippingRate module with Magento's component registrar.
 * This file is the entry point that Magento uses to discover and load
 * the module during the bootstrap process.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::MODULE,
    'MD_UpsShippingRate',
    __DIR__
);
