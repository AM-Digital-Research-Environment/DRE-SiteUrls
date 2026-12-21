<?php
declare(strict_types=1);

namespace DRESiteUrls\Settings;

use Doctrine\DBAL\Connection;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\PhpEnvironment\Request as PhpRequest;
use Laminas\Stdlib\RequestInterface;
use Laminas\View\Helper\ServerUrl;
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
     * On a site's own host, make `serverUrl()` name that host.
     *
     * Omeka S 4.3 added a Server URL setting that fixes the scheme and host of
     * `serverUrl()`, so that a forged `Host` header can no longer change the
     * absolute links Omeka writes. On a site's own host that setting would be
     * wrong: canonical links, Open Graph URLs and `force_canonical` links to
     * the site's own pages would name the primary host. The host is set here
     * only when it is one the rules give to a site, which an administrator
     * entered, so the protection holds for every other name. Without the
     * setting (Omeka 4.2, or left empty) this sets what Laminas would have
     * detected anyway.
     */
    public static function pointServerUrl(object $helper): bool
    {
        $host = UrlMap::currentHost();
        if (!$helper instanceof ServerUrl || $host === null || !UrlMap::onDedicatedHost()) {
            return false;
        }
        $scheme = UrlMap::scheme();
        // Scheme and port first: setHost() appends a non-default port.
        $helper->setScheme($scheme);
        $helper->setPort(UrlMap::port() ?? ($scheme === 'https' ? 443 : 80));
        $helper->setHost($host);
        return true;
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
