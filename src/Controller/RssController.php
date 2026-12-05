<?php
/**
 * Displays front views.
 * php version 8.6
 *
 * @category Controller
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\CategoryService;
use App\Service\ConfigurationService;
use App\Service\ImageCacheService;
use App\Service\RssProviderInterface;

/**
 * Shows news from RSS,
 *
 * @category Controller
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class RssController extends BaseController
{
    /**
     * @param CategoryService       $categoryService      category configuration
     * @param ConfigurationService  $configurationService application configuration
     * @param RssProviderInterface  $rssProvider          RSS news provider
     * @param ImageCacheService     $imageCache           local RSS image cache
     */
    public function __construct(
        CategoryService $categoryService,
        ConfigurationService $configurationService,
        private RssProviderInterface $rssProvider,
        private ImageCacheService $imageCache,
    ) {
        parent::__construct($categoryService, $configurationService);
    }

    /**
     * Display homepage.
     *
     * @return Response
     */
    #[Route('/', name: 'homepage_show')]
    public function displayHome(): Response
    {
        $homePageNewsPerCategory = (int) $this->configurationService->get(
            'homepage_news_per_category'
        );

        $highlitedCategoryName = array_key_first($this->categories);
        if (! is_string($highlitedCategoryName)) {
            throw $this->createNotFoundException('No categories configured.');
        }

        $highlitedCategoryData = $this->categories[$highlitedCategoryName];
        $highlitedNews = $this->rssProvider->getNewsFromUrls(
            $this->categoryUrls($highlitedCategoryData),
            $homePageNewsPerCategory
        );

        $firstNews = $highlitedNews[0] ?? null;
        if (is_array($firstNews) && isset($firstNews['imageUrl']) && is_string($firstNews['imageUrl'])) {
            $this->imageCache->warmup($firstNews['imageUrl'], ['hero_sm', 'hero']);
        }

        $standardCategories = $this->categories;
        array_shift($standardCategories);

        $standardCategoriesNews = [];
        foreach ($standardCategories as $standardCategoryName => $standardCategory) {
            $categoryNews = $this->rssProvider->getNewsFromUrls(
                $this->categoryUrls($standardCategory),
                $homePageNewsPerCategory
            );

            $standardCategoriesNews[$standardCategoryName] = $categoryNews;
        }

        return $this->withHttpCache(
            $this->render(
                'home.html.twig',
                [
                    'categories' => $this->categories,
                    'highlitedCategory' => $highlitedCategoryData,
                    'highlitedCategoryName' => $highlitedCategoryName,
                    'highlitedNews' => $highlitedNews,
                    'standardCategories' => $standardCategories,
                    'standardCategoriesNews' => $standardCategoriesNews,
                ]
            )
        );
    }

    /**
     * Display RSS feed.
     *
     * @param Request $request      request data
     * @param string  $categoryName name of category
     *
     * @return Response
     */
    #[Route('/category/{categoryName}', name: 'category_show')]
    public function displayRss(Request $request, string $categoryName): Response
    {
        $perPage = max(1, (int) $this->configurationService->get('category_per_page'));
        $limit = $perPage * max(1, (int) $this->configurationService->get('category_pages_number'));
        $pageNum = $request->query->getInt('p', 1);

        $categories = $this->categories;

        if (! isset($this->categories[$categoryName])) {
            throw $this->createNotFoundException('Category not found.');
        }

        $selectedCategoryData = $this->categories[$categoryName];

        $allNews = $this->rssProvider->getNewsFromUrls(
            $this->categoryUrls($selectedCategoryData),
            $limit
        );

        $newsCount = count($allNews);
        $pagesCount = ceil($newsCount / $perPage);

        // Split news in pages.
        $allNews = array_chunk($allNews, $perPage);

        if (array_key_exists($pageNum - 1, $allNews)) {
            $allNews = $allNews[$pageNum - 1];
        } else {
            $allNews = null;
        }

        return $this->withHttpCache(
            $this->render(
                'rss.html.twig',
                [
                    'allNews' => $allNews,
                    'categories' => $categories,
                    'selectedCategory' => $selectedCategoryData,
                    'selectedCategoryName' => $categoryName,
                    'pagesCount' => $pagesCount,
                    'pageNum' => $pageNum,
                ]
            )
        );
    }

    /**
     * @param mixed $category category configuration
     *
     * @return string[]
     */
    private function categoryUrls(mixed $category): array
    {
        if (! is_array($category) || ! isset($category['urls']) || ! is_array($category['urls'])) {
            return [];
        }

        $urls = [];
        foreach ($category['urls'] as $url) {
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }

        return $urls;
    }
}
