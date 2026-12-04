<?php
/**
 * Service to get news from external sources.
 * php version 8.2.4
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Service;

use SimpleXMLElement;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Retrieves news from external RSS.
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class RssService implements RssProviderInterface
{
    /**
     * @param HttpClientInterface  $httpClient           HTTP client for feed downloads
     * @param ConfigurationService $configurationService application configuration
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        private ConfigurationService $configurationService,
    ) {
    }

    /**
     * Downloads news from RSS channels.
     *
     * @param string[] $urls  links to news sources
     * @param int      $limit limit of retrieved news
     *
     * @return mixed[]
     */
    public function getNewsFromUrls(array $urls, int $limit = 36): array
    {
        return self::sortByDateAndLimit($this->fetchFromUrls($urls), $limit);
    }

    /**
     * Fetches and parses all given feeds in parallel.
     *
     * @param string[] $urls links to news sources
     *
     * @return mixed[]
     */
    public function fetchFromUrls(array $urls): array
    {
        $responses = [];
        foreach ($urls as $url) {
            $responses[$url] = $this->httpClient->request(
                'GET',
                $url,
                [
                    'timeout' => 8,
                    'headers' => [
                        'Accept' => 'application/rss+xml, application/xml, text/xml',
                    ],
                ]
            );
        }

        $allNews = [];
        foreach ($responses as $response) {
            $content = $this->readResponseBody($response);
            if ($content === null) {
                continue;
            }

            $allNews = array_merge($allNews, $this->parseRssXml($content));
        }

        return $allNews;
    }

    /**
     * Sorts news by publication date and applies the item limit.
     *
     * @param mixed[] $allNews unsorted news items
     * @param int     $limit   limit of retrieved news
     *
     * @return mixed[]
     */
    public static function sortByDateAndLimit(array $allNews, int $limit): array
    {
        usort(
            $allNews,
            static function (array $a, array $b): int {
                $aPubDate = strtotime((string) ($a['feedItem']['pubDate'] ?? ''));
                if (! $aPubDate) {
                    $aPubDate = strtotime('now');
                }

                $bPubDate = strtotime((string) ($b['feedItem']['pubDate'] ?? ''));
                if (! $bPubDate) {
                    $bPubDate = strtotime('now');
                }

                return $bPubDate <=> $aPubDate;
            }
        );

        return array_slice($allNews, 0, $limit);
    }

    /**
     * @param ResponseInterface $response HTTP response
     */
    private function readResponseBody(ResponseInterface $response): ?string
    {
        try {
            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $content = $response->getContent();
        } catch (\Throwable) {
            return null;
        }

        if ($content === '') {
            return null;
        }

        return $content;
    }

    /**
     * @return mixed[]
     */
    private function parseRssXml(string $content): array
    {
        $previous = libxml_use_internal_errors(true);
        $rssFeed = simplexml_load_string($content);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($rssFeed === false || ! isset($rssFeed->channel->item)) {
            return [];
        }

        $rssLimit = (int) ($this->configurationService->get('rss_limit') ?? 36);
        $newsItems = [];
        $count = 0;

        foreach ($rssFeed->channel->item as $feedItem) {
            if ($count >= $rssLimit) {
                break;
            }

            $newsItems[] = $this->mapFeedItem($feedItem, $rssFeed);
            $count++;
        }

        return $newsItems;
    }

    /**
     * @return mixed[]
     */
    private function mapFeedItem(SimpleXMLElement $feedItem, SimpleXMLElement $rssFeed): array
    {
        $imageUrl = null;
        $media = $feedItem->children('media', true);
        if ($media && isset($media->content)) {
            $attributes = $media->content->attributes();
            if ($attributes && isset($attributes['url'])) {
                $imageUrl = (string) $attributes['url'];
            }
        }

        return [
            'imageUrl' => $imageUrl,
            'copyright' => isset($rssFeed->channel->copyright)
                ? (string) $rssFeed->channel->copyright
                : null,
            'feedItem' => [
                'title' => (string) $feedItem->title,
                'link' => (string) $feedItem->link,
                'description' => (string) $feedItem->description,
                'pubDate' => (string) $feedItem->pubDate,
            ],
        ];
    }
}
