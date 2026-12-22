<?php
declare(strict_types=1);

namespace DRESiteUrls\Settings;

use Closure;
use Doctrine\DBAL\Connection;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\PhpEnvironment\Request as PhpRequest;
use Laminas\Stdlib\RequestInterface;
use Laminas\View\Helper\ServerUrl;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Fills {@see UrlMap} for this request: the stored setting, the sites that
 * are public, and the host, scheme and port the request came in on.
 *
 * Costs one small query (`site`) per request, and only once the rules are
 * switched on. Any failure (a database that is not installed yet, a setting
 * from a future version) is logged and leaves the map without rules, which is
 * core's behaviour: the module must never be the reason a page does not load.
 */
final class Bootstrap
{
    public static function configure(ContainerInterface $services, ?RequestInterface $request): void
    {
        UrlMap::reset();
        try {
            $settings = $services->get('Omeka\Settings');
            $rules = Rules::normalise($settings->get(Rules::SETTING));
            $active = [];
            if ($rules['enabled'] && $rules['sites'] !== []) {
                $active = Rules::active(
                    $rules,
                    self::sites($services->get('Omeka\Connection')),
                    Rules::reservedSegments($services->get('Config')['router']['routes'] ?? [])
                );
            }
            $primaryHost = $active === [] ? null : $rules['primary_host'];

            $uri = $request instanceof PhpRequest ? $request->getUri() : null;
            $host = $uri === null ? null : $uri->getHost();
            if (!is_string($host) || $host === '') {
                UrlMap::configure($active, $primaryHost, null, serverOrigin: self::serverOrigin($services));
                return;
            }
            [$scheme, $port] = self::schemeAndPort(
                $settings->get('server_url'),
                (string) $uri->getScheme(),
                $uri->getPort()
            );
            UrlMap::configure(
                $active,
                $primaryHost,
                $host,
                $scheme,
                $port,
                (string) $request->getBasePath(),
                $rules['redirect_status']
            );
        } catch (Throwable $exception) {
            UrlMap::reset();
            $services->get('Omeka\Logger')->err('DRE Site URLs: the rules are not applied: ' . $exception->getMessage());
        }
    }

    /**
     * The scheme and port of the links this module writes.
     *
     * Omeka S 4.3's Server URL setting decides as it does for core's own
     * links ({@see \Omeka\Service\ViewHelper\ServerUrlFactory}): `https`
     * there always wins, which is what a server behind a proxy that hides TLS
     * needs, `http` leaves the scheme to the request, and a port there is the
     * port. Without the setting (Omeka 4.2, or left empty), the request's.
     *
     * @param mixed $serverUrl The `server_url` setting.
     * @return array{0: string, 1: ?int}
     */
    public static function schemeAndPort($serverUrl, string $requestScheme, ?int $requestPort): array
    {
        $scheme = $requestScheme === 'http' ? 'http' : 'https';
        $parts = is_string($serverUrl) && $serverUrl !== '' ? parse_url($serverUrl) : false;
        if (
            !is_array($parts)
            || ($parts['host'] ?? '') === ''
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
        ) {
            return [$scheme, $requestPort];
        }
        if ($parts['scheme'] === 'https') {
            return ['https', $parts['port'] ?? 443];
        }
        return [$scheme, $parts['port'] ?? $requestPort];
    }

    /**
     * What `serverUrl()` answers outside HTTP, or null while nothing has told
     * it a host. A job's process has no request to read a scheme from; core
     * passes it the address the job was started from (perform-job.php's
     * `--server-url`) and sets it on the helper, after this module's
     * bootstrap. Hence a closure.
     *
     * @return Closure(): ?array{scheme: string, host: string, port: ?int}
     */
    private static function serverOrigin(ContainerInterface $services): Closure
    {
        return static function () use ($services): ?array {
            $helper = $services->get('ViewHelperManager')->get('ServerUrl');
            // A non-default port is part of the helper's host.
            $parts = $helper instanceof ServerUrl && (string) $helper->getHost() !== '' ? parse_url($helper()) : false;
            if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
                return null;
            }
            return ['scheme' => $parts['scheme'], 'host' => $parts['host'], 'port' => $parts['port'] ?? null];
        };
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
