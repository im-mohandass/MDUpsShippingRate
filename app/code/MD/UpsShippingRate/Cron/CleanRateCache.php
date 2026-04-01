<?php

/**
 * Cron Job: Clean UPS Rate Cache
 *
 * Periodically clears expired UPS rate cache entries to prevent
 * stale data accumulation and keep the cache storage lean.
 *
 * While Magento's cache framework handles TTL-based expiration
 * automatically, this cron provides an explicit cleanup mechanism
 * for the MD_UPS_RATE cache tag, ensuring all related entries are
 * purged on a predictable schedule.
 *
 * Schedule: Runs daily at 3:00 AM (configured in etc/crontab.xml)
 *
 * @category  MD
 * @package   MD_UpsShippingRate
 */

declare(strict_types=1);

namespace MD\UpsShippingRate\Cron;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use MD\UpsShippingRate\Logger\Logger;

class CleanRateCache
{
    /**
     * Cache tag used by all UPS rate cache entries
     */
    private const CACHE_TAG = 'MD_UPS_RATE';

    /**
     * @var CacheInterface Magento's unified cache interface
     */
    private CacheInterface $cache;

    /**
     * @var TypeListInterface Cache type management for selective cleanup
     */
    private TypeListInterface $cacheTypeList;

    /**
     * @var Logger Dedicated module logger
     */
    private Logger $logger;

    /**
     * @param CacheInterface    $cache         Magento cache
     * @param TypeListInterface $cacheTypeList  Cache type manager
     * @param Logger            $logger         Module logger
     */
    public function __construct(
        CacheInterface $cache,
        TypeListInterface $cacheTypeList,
        Logger $logger
    ) {
        $this->cache = $cache;
        $this->cacheTypeList = $cacheTypeList;
        $this->logger = $logger;
    }

    /**
     * Execute the cache cleanup
     *
     * Removes all cache entries tagged with MD_UPS_RATE.
     * This includes both rate response caches and OAuth2 token caches.
     *
     * @return void
     */
    public function execute(): void
    {
        try {
            // Clean all cache entries with our custom tag
            $this->cache->clean([self::CACHE_TAG]);

            $this->logger->info('UPS Cron: Rate cache cleaned successfully.');
        } catch (\Exception $e) {
            $this->logger->error('UPS Cron: Failed to clean rate cache.', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
