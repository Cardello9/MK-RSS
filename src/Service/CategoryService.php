<?php
/**
 * Service to get categories.
 * php version 8.2.4
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Service;

use Symfony\Component\Yaml\Yaml;

/**
 * Service enables getting categories from config.
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class CategoryService
{
    /**
     * Parsed category configuration.
     *
     * @var mixed[]|null
     */
    private ?array $categories = null;

    /**
     * Get categories from configuration.
     *
     * @return mixed[]
     */
    public function getCategories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }

        $configFile = file_get_contents(__DIR__ . '/../../config/categories.yaml');

        if (! $configFile) {
            $this->categories = [];

            return $this->categories;
        }

        $yaml = Yaml::parse($configFile);
        $this->categories = is_array($yaml) ? $yaml : [];

        return $this->categories;
    }
}
