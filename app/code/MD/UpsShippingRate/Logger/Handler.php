<?php

/**
 * Custom Monolog Handler for UPS Shipping Rate Logging
 *
 * Directs all UPS-related log messages to a dedicated log file:
 *   var/log/md_ups_shipping.log
 *
 * This keeps UPS API request/response logs separate from the main
 * Magento system logs, making it easier to debug shipping issues
 * without sifting through unrelated log entries.
 *
 * The handler is registered via di.xml as a virtualType or explicit
 * type argument for the custom Logger class.
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Logger;

use Magento\Framework\Logger\Handler\Base;
use Monolog\Logger as MonologLogger;

class Handler extends Base
{
    /**
     * Minimum log level that this handler will process
     *
     * DEBUG level captures everything; in production, the carrier model
     * only sends debug-level messages when admin config "Debug Mode" is on.
     *
     * @var int
     */
    protected $loggerType = MonologLogger::DEBUG;

    /**
     * Path to the dedicated log file relative to Magento root
     *
     * @var string
     */
    protected $fileName = '/var/log/md_ups_shipping.log';
}
