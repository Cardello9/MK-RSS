<?php
/**
 * Service to get configuration.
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
 * Service to get parameters from configuration.
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class ConfigurationService
{
    /**
     * Parsed application configuration.
     *
     * @var mixed[]|null
     */
    private ?array $config = null;

    /**
     * Get configuration by name.
     *
     * @param string $name name of configuration value
     *
     * @return mixed
     */
    public function get(string $name): mixed
    {
        $yaml = $this->all();

        if (array_key_exists($name, $yaml)) {
            return $yaml[$name];
        }

        return null;
    }

    /**
     * @return mixed[]
     */
    private function all(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $configFile = file_get_contents(__DIR__ . '/../../config/appConfig.yaml');

        if (! $configFile) {
            $this->config = [];

            return $this->config;
        }

        $yaml = Yaml::parse($configFile);
        $this->config = is_array($yaml) ? $yaml : [];

        return $this->config;
    }
}
