<?php

/**
 * Custom Logger for UPS Shipping Rate Module
 *
 * Extends Monolog\Logger to provide a dedicated logging channel
 * for UPS shipping operations. This logger is injected via DI
 * wherever UPS-specific logging is needed (carrier model, API
 * service, auth service, etc.).
 *
 * DI Configuration (in di.xml):
 *   <type name="MD\UpsShippingRate\Logger\Logger">
 *       <arguments>
 *           <argument name="name" xsi:type="string">md_ups_shipping</argument>
 *           <argument name="handlers" xsi:type="array">
 *               <item name="system" xsi:type="object">MD\UpsShippingRate\Logger\Handler</item>
 *           </argument>
 *       </arguments>
 *   </type>
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Logger;

use Monolog\Logger as MonologLogger;

class Logger extends MonologLogger
{
}
