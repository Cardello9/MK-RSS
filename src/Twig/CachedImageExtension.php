<?php
/**
 * Twig helper for locally cached news images.
 * php version 8.6
 *
 * @category Twig
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Twig;

use App\Service\ImageCacheService;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Converts remote image URLs into local cached media URLs.
 *
 * @category Twig
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class CachedImageExtension extends AbstractExtension
{
    /**
     * @param ImageCacheService     $imageCache   image cache
     * @param UrlGeneratorInterface $urlGenerator route generator
     * @param Packages              $assets       asset packages
     */
    public function __construct(
        private ImageCacheService $imageCache,
        private UrlGeneratorInterface $urlGenerator,
        private Packages $assets,
    ) {
    }

    /**
     * @return TwigFilter[]
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('cached_image', $this->cachedImage(...)),
            new TwigFilter('cached_image_srcset', $this->cachedImageSrcset(...)),
        ];
    }

    /**
     * @param string|null $url     original image URL
     * @param string      $variant hero, hero_sm or card
     */
    public function cachedImage(?string $url, string $variant = 'card'): string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || ! $this->imageCache->isValidVariant($variant)) {
            return $this->assets->getUrl(
                $variant === 'card' ? 'images/placeholder.svg' : 'images/placeholder_large.svg'
            );
        }

        return $this->urlGenerator->generate(
            'media_show',
            [
                'variant' => $variant,
                'hash' => $this->imageCache->signature($url, $variant),
                'ext' => $this->imageCache->extension(),
                'u' => $this->imageCache->encodeUrl($url),
            ]
        );
    }

    /**
     * @param string|null $url original image URL
     */
    public function cachedImageSrcset(?string $url): string
    {
        return $this->cachedImage($url, 'hero_sm') . ' 800w, '
            . $this->cachedImage($url, 'hero') . ' 1200w';
    }
}
