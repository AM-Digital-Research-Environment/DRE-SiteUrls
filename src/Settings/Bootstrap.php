<?php
declare(strict_types=1);

namespace DRESiteUrls\Settings;

use Doctrine\DBAL\Connection;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\PhpEnvironment\Request as PhpRequest;
use Laminas\Stdlib\RequestInterface;
use Throwable;

/**
 * Fills {@see UrlMap} for this request: the stored setting, the sites that
 * are public, and the host, scheme and port the request came in on.
 *
 * Costs one small query (`site`) per request, and only once the rules are
 * switched on. Any failure (a database that is not installed yet, a setting
 * from a future version) leaves the map empty, which is core's behaviour:
 * the module must never be the reason a page does not load.
 */
final class Bootstrap
{
    /**
     * @param mixed $stored The `dre_site_urls` setting.
     */
    public static function configure($stored, Connection $connection, ?RequestInterface $request): void
    {
        UrlMap::reset();
        try {
            $settings = Rules::normalise($stored);
            if (!$settings['enabled'] || $settings['sites'] === []) {
                return;
            }
            $rules = Rules::active($settings, self::sites($connection));
            if ($rules === []) {
                return;
            }
            $host = null;
            $scheme = 'https';
            $port = null;
            $basePath = '';
            if ($request instanceof PhpRequest) {
                $uri = $request->getUri();
                $host = $uri->getHost();
                $scheme = (string) ($uri->getScheme() ?: 'https');
                $port = $uri->getPort();
                $basePath = (string) $request->getBasePath();
            }
            UrlMap::configure(
                $rules,
                $settings['primary_host'],
                is_string($host) && $host !== '' ? $host : null,
                $scheme,
                is_int($port) ? $port : null,
                $basePath,
                $settings['redirect_status']
            );
        } catch (Throwable $exception) {
            UrlMap::reset();
        }
    }

    /**
     * @return array<int, array{slug: string, is_public: bool}>
     */
    public static function sites(Connection $connection): array
    {
        $sites = [];
        foreach ($connection->fetchAllAssociative('SELECT id, slug, is_public FROM site') as $row) {
            $sites[(int) $row['id']] = [
                'slug' => (string) $row['slug'],
                'is_public' => (bool) $row['is_public'],
            ];
        }
        return $sites;
    }
}
