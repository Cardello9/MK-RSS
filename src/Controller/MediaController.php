<?php
/**
 * Serves cached, resized news images.
 * php version 8.6
 *
 * @category Controller
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Controller;

use App\Service\ImageCacheService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public endpoint for locally cached RSS images.
 *
 * @category Controller
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class MediaController extends AbstractController
{
    /**
     * @param ImageCacheService $imageCache image cache
     * @param Packages          $assets     public assets
     */
    public function __construct(
        private ImageCacheService $imageCache,
        private Packages $assets,
    ) {
    }

    /**
     * @param Request $request request data
     * @param string  $variant hero, hero_sm or card
     * @param string  $hash    HMAC of the source URL
     * @param string  $ext     webp or jpg
     */
    #[Route(
        '/media/{variant}/{hash}.{ext}',
        name: 'media_show',
        requirements: [
            'variant' => 'hero|hero_sm|card',
            'hash' => '[a-f0-9]{64}',
            'ext' => 'webp|jpg',
        ]
    )]
    public function show(Request $request, string $variant, string $hash, string $ext): Response
    {
        if ($ext !== $this->imageCache->extension()) {
            throw $this->createNotFoundException('Image variant not found.');
        }

        $sourceUrl = $this->imageCache->decodeUrl((string) $request->query->get('u', ''));
        if ($sourceUrl === null || ! $this->imageCache->isValidSignature($sourceUrl, $variant, $hash)) {
            throw $this->createNotFoundException('Image not found.');
        }

        $path = $this->imageCache->getCachedFile($variant, $sourceUrl);
        if ($path === null) {
            $placeholder = $variant === 'card'
                ? 'images/placeholder.svg'
                : 'images/placeholder_large.svg';

            return new RedirectResponse($this->assets->getUrl($placeholder), Response::HTTP_FOUND);
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $this->imageCache->mimeType($path));
        $response->setPublic();
        $response->setMaxAge(31_536_000);
        $response->setImmutable(true);
        $response->headers->addCacheControlDirective('immutable');

        return $response;
    }
}
