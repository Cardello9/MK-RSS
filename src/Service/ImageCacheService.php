<?php
/**
 * Downloads, resizes and caches remote news images.
 * php version 8.6
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */

namespace App\Service;

use GdImage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Stores resized news images under the application cache directory.
 *
 * @category Service
 * @package  MK\rss\Controller
 * @author   Maciej Kardel <maciej.kardel@gmail.com>
 * @license  MIT License
 * @link     https://github.com/Cardello9/MK-RSS
 */
class ImageCacheService
{
    private const MAX_BYTES = 12_000_000;
    private const MAX_REDIRECTS = 3;
    private const DOWNLOAD_TIMEOUT = 15;

    /**
     * @var array<string, int>
     */
    private const VARIANTS = [
        'hero' => 1200,
        'hero_sm' => 800,
        'card' => 640,
    ];

    /**
     * @param HttpClientInterface $httpClient HTTP client for image downloads
     * @param string              $cacheDir   writable cache directory
     * @param string              $secret     application secret
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%kernel.cache_dir%')]
        private string $cacheDir,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    /**
     * @param string $url     original image URL
     * @param string $variant hero or card
     */
    public function signature(string $url, string $variant): string
    {
        return hash_hmac('sha256', $variant . '|' . $url, $this->secret);
    }

    /**
     * @param string $url original image URL
     */
    public function encodeUrl(string $url): string
    {
        return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
    }

    /**
     * @param string $encoded base64url-encoded image URL
     */
    public function decodeUrl(string $encoded): ?string
    {
        $padded = strtr($encoded, '-_', '+/');
        $pad = strlen($padded) % 4;
        if ($pad > 0) {
            $padded .= str_repeat('=', 4 - $pad);
        }

        $url = base64_decode($padded, true);
        if (! is_string($url) || $url === '') {
            return null;
        }

        return $url;
    }

    /**
     * @param string $url       original image URL
     * @param string $variant   hero or card
     * @param string $signature HMAC signature
     */
    public function isValidSignature(string $url, string $variant, string $signature): bool
    {
        return hash_equals($this->signature($url, $variant), $signature);
    }

    public function extension(): string
    {
        return $this->supportsWebp() ? 'webp' : 'jpg';
    }

    /**
     * @param string $variant hero, hero_sm or card
     */
    public function isValidVariant(string $variant): bool
    {
        return isset(self::VARIANTS[$variant]);
    }

    /**
     * Downloads a remote image once and writes missing local variants.
     *
     * @param string   $sourceUrl original image URL
     * @param string[] $variants  hero, hero_sm and/or card
     */
    public function warmup(string $sourceUrl, array $variants): void
    {
        $sourceUrl = trim($sourceUrl);
        if ($sourceUrl === '' || ! $this->isSafeRemoteUrl($sourceUrl)) {
            return;
        }

        $missing = [];
        $hash = hash('sha256', $sourceUrl);
        foreach ($variants as $variant) {
            if (! $this->isValidVariant($variant)) {
                continue;
            }

            $cached = $this->cachedPath($variant, $hash);
            if (! $this->isUsableFile($cached)) {
                $missing[] = $variant;
            }
        }

        if ($missing === []) {
            return;
        }

        $binary = $this->download($sourceUrl);
        if ($binary === null) {
            return;
        }

        foreach ($missing as $variant) {
            $cached = $this->cachedPath($variant, $hash);
            $this->ensureDirectory(dirname($cached));
            $lockHandle = fopen(dirname($cached) . '/' . $hash . '.lock', 'c');
            if ($lockHandle === false) {
                continue;
            }

            try {
                if (! flock($lockHandle, LOCK_EX)) {
                    continue;
                }

                if ($this->isUsableFile($cached)) {
                    continue;
                }

                $this->writeResized($binary, $cached, self::VARIANTS[$variant]);
            } finally {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
    }

    /**
     * Returns a cached file path, downloading and resizing when needed.
     *
     * @param string $variant   hero or card
     * @param string $sourceUrl original image URL
     */
    public function getCachedFile(string $variant, string $sourceUrl): ?string
    {
        if (! $this->isValidVariant($variant) || ! $this->isSafeRemoteUrl($sourceUrl)) {
            return null;
        }

        $hash = hash('sha256', $sourceUrl);
        $cached = $this->cachedPath($variant, $hash);
        if ($this->isUsableFile($cached)) {
            return $cached;
        }

        $this->ensureDirectory(dirname($cached));
        $lockHandle = fopen(dirname($cached) . '/' . $hash . '.lock', 'c');
        if ($lockHandle === false) {
            return null;
        }

        try {
            if (! flock($lockHandle, LOCK_EX)) {
                return null;
            }

            if ($this->isUsableFile($cached)) {
                return $cached;
            }

            $binary = $this->download($sourceUrl);
            if ($binary === null) {
                return null;
            }

            if (! $this->writeResized($binary, $cached, self::VARIANTS[$variant])) {
                return null;
            }

            return $cached;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * @param string $path file path
     */
    public function mimeType(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        if (! is_string($mime) || ! str_starts_with($mime, 'image/')) {
            return $this->supportsWebp() ? 'image/webp' : 'image/jpeg';
        }

        return $mime;
    }

    private function cachedPath(string $variant, string $hash): string
    {
        return $this->cacheDir . '/media/cache/v2/' . $variant . '/' . $hash . '.' . $this->extension();
    }

    private function isUsableFile(string $path): bool
    {
        return is_file($path) && filesize($path) > 0;
    }

    private function download(string $url): ?string
    {
        $current = $url;
        for ($redirect = 0; $redirect <= self::MAX_REDIRECTS; $redirect++) {
            if (! $this->isSafeRemoteUrl($current)) {
                return null;
            }

            try {
                $response = $this->httpClient->request(
                    'GET',
                    $current,
                    [
                        'timeout' => self::DOWNLOAD_TIMEOUT,
                        'max_redirects' => 0,
                        'headers' => [
                            'Accept' => 'image/webp,image/avif,image/jpeg,image/png,image/gif,*/*',
                            'User-Agent' => 'Mozilla/5.0 (compatible; MK-RSS/1.0)',
                        ],
                        'on_progress' => static function (int $downloaded, int $downloadSize): void {
                            if ($downloaded > self::MAX_BYTES || $downloadSize > self::MAX_BYTES) {
                                throw new \RuntimeException('Remote image is too large.');
                            }
                        },
                    ]
                );

                $status = $response->getStatusCode();
                if (in_array($status, [301, 302, 303, 307, 308], true)) {
                    $headers = $response->getHeaders(false);
                    $location = $headers['location'][0] ?? '';
                    if ($location === '') {
                        return null;
                    }

                    $current = $this->resolveRedirectUrl($current, $location);
                    continue;
                }

                if ($status !== 200) {
                    return null;
                }

                $content = $response->getContent(false);
            } catch (\Throwable) {
                return null;
            }

            if ($content === '' || strlen($content) > self::MAX_BYTES) {
                return null;
            }

            return $content;
        }

        return null;
    }

    private function resolveRedirectUrl(string $current, string $location): string
    {
        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }

        $parts = parse_url($current);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return $location;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $path = (string) ($parts['path'] ?? '/');
        $directory = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/') + 1) : '/';

        return $origin . $directory . $location;
    }

    private function writeResized(string $binary, string $target, int $maxWidth): bool
    {
        if (! extension_loaded('gd')) {
            return false;
        }

        $image = @imagecreatefromstring($binary);
        if (! $image instanceof GdImage) {
            return false;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        if ($width > $maxWidth) {
            $newHeight = (int) max(1, (int) round($height * $maxWidth / $width));
            $scaled = imagescale($image, $maxWidth, $newHeight);
            if (! $scaled instanceof GdImage) {
                return false;
            }

            $image = $scaled;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $temp = $target . '.tmp';
        $ok = $this->supportsWebp()
            ? $this->writeWebp($image, $temp)
            : $this->writeJpeg($image, $temp);

        if ($ok !== true || ! $this->isUsableFile($temp)) {
            if (is_file($temp)) {
                unlink($temp);
            }

            return false;
        }

        return rename($temp, $target);
    }

    private function writeWebp(GdImage $image, string $path): bool
    {
        imagealphablending($image, true);
        imagesavealpha($image, true);

        return imagewebp($image, $path, 70) === true;
    }

    private function writeJpeg(GdImage $image, string $path): bool
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        if (! $canvas instanceof GdImage) {
            return false;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        if ($white === false) {
            return false;
        }

        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);

        return imagejpeg($canvas, $path, 75) === true;
    }

    private function supportsWebp(): bool
    {
        if (! function_exists('imagewebp') || ! extension_loaded('gd')) {
            return false;
        }

        $info = gd_info();

        return array_key_exists('WebP Support', $info) && $info['WebP Support'] === true;
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        mkdir($directory, 0775, true);
    }

    private function isSafeRemoteUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048) {
            return false;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', 'metadata.google.internal'], true)) {
            return false;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        $ips = $this->resolveHostIps($host);
        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return string[]
     */
    private function resolveHostIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $ips = [];
        $ipv4 = gethostbynamel($host);
        if (is_array($ipv4)) {
            $ips = $ipv4;
        }

        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
