<?php
/**
 * Base Controller for front views.
 * php version 8.2.4
 *
 * @category Controller
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\Service\CategoryService;
use App\Service\ConfigurationService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base Controller to extend.
 *
 * @category Controller
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class BaseController extends AbstractController
{
    /**
     * News categories from configuration.
     *
     * @var mixed[]
     */
    protected array $categories;

    /**
     * Prepare categories.
     *
     * @param CategoryService      $categoryService      category configuration
     * @param ConfigurationService $configurationService application configuration
     */
    public function __construct(
        CategoryService $categoryService,
        protected ConfigurationService $configurationService,
    ) {
        $this->categories = $categoryService->getCategories();
    }

    /**
     * Marks a public page as cacheable by browsers and reverse proxies.
     */
    protected function withHttpCache(Response $response): Response
    {
        $maxAge = (int) ($this->configurationService->get('http_cache_max_age') ?? 60);
        if ($maxAge < 1) {
            $maxAge = 60;
        }

        $response->setPublic();
        $response->setMaxAge($maxAge);
        $response->headers->addCacheControlDirective('must-revalidate');

        return $response;
    }
}
