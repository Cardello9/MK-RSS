<?php
/**
 * Cache proxy for RSS downloads.
 * php version 8.2.4
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Returns cached RSS items when available, otherwise delegates to RssService.
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
#[AsDecorator(decorates: RssService::class)]
class CachedRssService implements RssProviderInterface
{
    /**
     * @param RssService           $rssService           real RSS downloader
     * @param CacheInterface       $cache                application cache
     * @param ConfigurationService $configurationService application configuration
     */
    public function __construct(
        #[AutowireDecorated]
        private RssService $rssService,
        private CacheInterface $cache,
        private ConfigurationService $configurationService,
    ) {
    }

    /**
     * Downloads news from RSS channels, using a per-feed cache.
     *
     * @param string[] $urls  links to news sources
     * @param int      $limit limit of retrieved news
     *
     * @return mixed[]
     */
    public function getNewsFromUrls(array $urls, int $limit = 36): array
    {
        $ttl = (int) ($this->configurationService->get('rss_cache_ttl') ?? 300);
        if ($ttl < 1) {
            $ttl = 300;
        }

        $allNews = [];
        foreach ($urls as $url) {
            $cacheKey = 'rss_feed_' . md5($url);
            $feedNews = $this->cache->get(
                $cacheKey,
                function (ItemInterface $item) use ($url, $ttl): array {
                    $item->expiresAfter($ttl);

                    return $this->rssService->fetchFromUrls([$url]);
                }
            );
            $allNews = array_merge($allNews, $feedNews);
        }

        return RssService::sortByDateAndLimit($allNews, $limit);
    }
}
