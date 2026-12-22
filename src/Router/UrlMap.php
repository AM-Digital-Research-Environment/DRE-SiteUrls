<?php
declare(strict_types=1);

namespace DRESiteUrls\Router;

use Closure;

/**
 * Where each site's public URLs live, for this request.
 *
 * A site lives in one of three places:
 *
 * - on a host of its own, at its root (`wm2w.example.org/item/1`). The host
 *   may also be the primary host, which then serves that site at `/` and
 *   every other site under a prefix;
 * - on the primary host without the `/s` segment (`/amira/item/1`), when it
 *   is listed as bare;
 * - on the primary host at `/s/<slug>`, as in core, which is every site the
 *   rules do not name.
 *
 * Routes are built by Laminas' route plugin manager from configuration, with
 * no access to services, so the rules are held here, statically: the module's
 * bootstrap listener fills them once per request ({@see configure()}) from
 * the settings and the sites that are public, and the route and the redirect
 * listener read them. Only public sites are ever given rules, so a site that
 * is still private keeps core's URLs, and editors can preview it on the
 * primary host with their session.
 *
 * With no rules (the module installed but switched off), every method answers
 * as core would and the route is core's Segment.
 */
final class UrlMap
{
    /** @var array<string, string> slug => host (lower case, no port) */
    private static array $hosts = [];

    /** @var array<string, string> host => slug */
    private static array $sitesByHost = [];

    /** @var list<string> */
    private static array $bareSlugs = [];

    private static ?string $primaryHost = null;

    private static ?string $currentHost = null;

    private static string $scheme = 'https';

    private static ?int $port = null;

    private static string $basePath = '';

    private static int $redirectStatus = 302;

    /** @var (Closure(): ?array{scheme: string, host: string, port: ?int})|null */
    private static ?Closure $serverOrigin = null;

    /**
     * @param array<string, array{host?: ?string, bare?: bool}> $rules Active rules, keyed by site slug.
     * @param ?string $currentHost The host of the request being served; null outside HTTP (jobs, CLI).
     * @param (Closure(): ?array{scheme: string, host: string, port: ?int})|null $serverOrigin
     *        Outside HTTP: what Omeka's serverUrl() answers, or null when nothing has told it. Asked
     *        each time, because a job sets serverUrl() only after the modules have bootstrapped; it
     *        then takes the place of $scheme and $port.
     */
    public static function configure(
        array $rules,
        ?string $primaryHost,
        ?string $currentHost,
        string $scheme = 'https',
        ?int $port = null,
        string $basePath = '',
        int $redirectStatus = 302,
        ?Closure $serverOrigin = null
    ): void {
        self::reset();
        foreach ($rules as $slug => $rule) {
            $slug = (string) $slug;
            $host = self::normaliseHost($rule['host'] ?? null);
            if ($host !== null) {
                // A host serves one site; the settings form refuses a
                // duplicate, and the first one wins should one slip through.
                if (!isset(self::$sitesByHost[$host])) {
                    self::$hosts[$slug] = $host;
                    self::$sitesByHost[$host] = $slug;
                }
                continue;
            }
            if (!empty($rule['bare'])) {
                self::$bareSlugs[] = $slug;
            }
        }
        self::$primaryHost = self::normaliseHost($primaryHost);
        self::$currentHost = self::normaliseHost($currentHost);
        self::$scheme = $scheme === 'http' ? 'http' : 'https';
        self::$port = self::explicitPort($port);
        self::$basePath = rtrim($basePath, '/');
        self::$redirectStatus = $redirectStatus === 301 ? 301 : 302;
        self::$serverOrigin = $serverOrigin;
    }

    public static function reset(): void
    {
        self::$hosts = [];
        self::$sitesByHost = [];
        self::$bareSlugs = [];
        self::$primaryHost = null;
        self::$currentHost = null;
        self::$scheme = 'https';
        self::$port = null;
        self::$basePath = '';
        self::$redirectStatus = 302;
        self::$serverOrigin = null;
    }

    /** Whether any rule applies; when not, everything behaves as core. */
    public static function isActive(): bool
    {
        return self::$hosts !== [] || self::$bareSlugs !== [];
    }

    public static function primaryHost(): ?string
    {
        return self::$primaryHost;
    }

    public static function currentHost(): ?string
    {
        return self::$currentHost;
    }

    public static function scheme(): string
    {
        $scheme = self::serverOrigin()['scheme'] ?? self::$scheme;
        return $scheme === 'http' ? 'http' : 'https';
    }

    public static function port(): ?int
    {
        $origin = self::serverOrigin();
        return $origin === null ? self::$port : self::explicitPort($origin['port']);
    }

    /** @return array{scheme: string, host: string, port: ?int}|null */
    private static function serverOrigin(): ?array
    {
        return self::$serverOrigin === null ? null : (self::$serverOrigin)();
    }

    /**
     * A default port is left out of every URL; any other (a local stack on
     * :8080) is kept, since all its hosts answer on the same port.
     */
    private static function explicitPort(?int $port): ?int
    {
        return ($port === null || $port === 80 || $port === 443) ? null : $port;
    }

    public static function basePath(): string
    {
        return self::$basePath;
    }

    public static function redirectStatus(): int
    {
        return self::$redirectStatus;
    }

    /** @return array<string, string> slug => host */
    public static function hosts(): array
    {
        return self::$hosts;
    }

    /** @return list<string> */
    public static function bareSlugs(): array
    {
        return self::$bareSlugs;
    }

    public static function isBare(string $slug): bool
    {
        return in_array($slug, self::$bareSlugs, true);
    }

    /** The host a site has to itself, if any. */
    public static function hostFor(string $slug): ?string
    {
        return self::$hosts[$slug] ?? null;
    }

    /** The site served at the root of a host, if any. */
    public static function siteForHost(?string $host): ?string
    {
        $host = self::normaliseHost($host);
        return $host === null ? null : (self::$sitesByHost[$host] ?? null);
    }

    /** The site served at the root of the host of this request, if any. */
    public static function currentHostSite(): ?string
    {
        return self::siteForHost(self::$currentHost);
    }

    /**
     * Whether this request came in on a host given to one site that is not
     * the primary host: the public face of that site, and nothing else.
     */
    public static function onDedicatedHost(): bool
    {
        return self::$currentHost !== null
            && isset(self::$sitesByHost[self::$currentHost])
            && self::$currentHost !== self::$primaryHost;
    }

    /**
     * Whether the request came in on a host the rules know: the primary host
     * or a site's host. Requests on any other name (a container calling
     * `http://web/`, a bare IP address) are served but never redirected for
     * their host, and links stay relative to it.
     */
    public static function onKnownHost(): bool
    {
        return self::$currentHost !== null
            && (self::$currentHost === self::$primaryHost || isset(self::$sitesByHost[self::$currentHost]));
    }

    /** The host a site's pages belong on: its own, else the primary host. */
    public static function homeHostFor(string $slug): ?string
    {
        return self::$hosts[$slug] ?? self::$primaryHost;
    }

    /** The path a site's URLs start with, after the base path. */
    public static function prefixFor(string $slug): string
    {
        if (isset(self::$hosts[$slug])) {
            return '';
        }
        if (self::isBare($slug)) {
            return '/' . $slug;
        }
        return '/s/' . $slug;
    }

    /**
     * The host a link to this site must name, or null when a relative link
     * is right: the site lives on the host of this request, or the request
     * came in on a host the rules do not know and the site lives on the
     * primary host.
     */
    public static function linkHostFor(string $slug): ?string
    {
        $home = self::homeHostFor($slug);
        if ($home === null || $home === self::$currentHost) {
            return null;
        }
        if (!isset(self::$hosts[$slug]) && !self::onKnownHost()) {
            return null;
        }
        return $home;
    }

    /**
     * Whether a request for this site on the current host is on the right
     * host. Unknown hosts are never corrected (see {@see onKnownHost()}).
     */
    public static function isOnHomeHost(string $slug): bool
    {
        $home = self::homeHostFor($slug);
        if ($home === null || $home === self::$currentHost) {
            return true;
        }
        return !isset(self::$hosts[$slug]) && !self::onKnownHost();
    }

    /** `scheme://host[:port]` for a host. */
    public static function origin(string $host): string
    {
        $port = self::port();
        return self::scheme() . '://' . $host . ($port !== null ? ':' . $port : '');
    }

    /**
     * A site's base URL: absolute on its home host when $absolute, or when it
     * lives on another host than this request's; else root-relative. Never
     * ends in a slash, except for a site at the root of its host, which is
     * `…/`.
     */
    public static function siteBase(string $slug, bool $absolute = true): string
    {
        $prefix = self::prefixFor($slug);
        $path = self::$basePath . ($prefix === '' ? '/' : $prefix);
        $host = $absolute
            ? (self::homeHostFor($slug) ?? self::$currentHost ?? self::normaliseHost(self::serverOrigin()['host'] ?? null))
            : self::linkHostFor($slug);
        return $host === null ? $path : self::origin($host) . $path;
    }

    /**
     * A host as the rules compare it: lower case, without scheme, port,
     * path or trailing dot; null when empty or not a plausible host name.
     */
    public static function normaliseHost(?string $host): ?string
    {
        if ($host === null) {
            return null;
        }
        $host = strtolower(trim($host));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = (string) preg_replace('#[/?\#].*$#', '', $host);
        $host = (string) preg_replace('#:\d+$#', '', $host);
        $host = rtrim($host, '.');
        if ($host === '' || preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host) !== 1) {
            return null;
        }
        return $host;
    }
}
