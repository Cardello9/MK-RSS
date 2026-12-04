<?php
/**
 * Contract for retrieving news from RSS sources.
 * php version 8.2.4
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Service;

/**
 * Retrieves news from RSS feeds.
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
interface RssProviderInterface
{
    /**
     * Downloads news from RSS channels.
     *
     * @param string[] $urls  links to news sources
     * @param int      $limit limit of retrieved news
     *
     * @return mixed[]
     */
    public function getNewsFromUrls(array $urls, int $limit = 36): array;
}
