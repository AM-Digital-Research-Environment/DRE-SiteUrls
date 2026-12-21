<?php
declare(strict_types=1);

namespace DRESiteUrls\Router;

use Laminas\Router\Http\RouteMatch;
use Laminas\Router\Http\Segment;
use Laminas\Stdlib\RequestInterface as Request;
use Laminas\Uri\Http as HttpUri;

/**
 * Core's `site` route (`/s/:site-slug`), with the URLs {@see UrlMap} gives.
 *
 * Only the prefix changes. The defaults (`__NAMESPACE__`, `__SITE__`,
 * controller, action) and every child route, core's and other modules', are
 * the Part route's and stay as configured, so `/item/1` on a site's own host
 * is routed exactly as `/s/<slug>/item/1` is.
 *
 * Match liberally, assemble canonically (the pattern of IWAC-SEO's
 * SiteRoute and of CleanUrl's SegmentMain):
 *
 * - `/s/<slug>` always matches, as core's Segment does. When that is not the
 *   site's canonical address (it has a host or is bare, or it lives on
 *   another host), the match carries {@see self::REDIRECT_FROM}, the length
 *   of the prefix it matched, and the redirect listener answers it.
 * - `/<slug>` matches for a bare site, on any host but a site's own.
 * - On a host given to a site, an empty prefix matches that site: `/` is its
 *   home page and `/item/1` its item.
 *
 * Top-level routes are tried before this one (Laminas tries routes of equal
 * priority last-registered first, and only core's `top` comes before
 * `site`), so `/admin`, `/api`, `/files` and every module's own top-level
 * route keep working on every host. A bare slug that equals such a segment
 * would never be reached; the settings form refuses one.
 *
 * Assembling a site that lives on another host than the request's sets that
 * host on the URI being built: Laminas' TreeRouteStack then returns an
 * absolute URL, exactly as it does for its own Hostname route. Links across
 * hosts are therefore right wherever Omeka builds them through the router:
 * `$site->siteUrl()`, `$resource->siteUrl()`, navigation, `$this->url()`.
 */
class SiteRoute extends Segment
{
    /** Route-match parameter: length of a non-canonical prefix the request used. */
    public const REDIRECT_FROM = '__DRESITEURLS_REDIRECT_FROM__';

    private const SLUG = 'site-slug';

    /**
     * $pathOffset keeps Segment's documented type; Laminas' Part route passes
     * an int offset (0 when the stack has no base URL).
     *
     * @param array<mixed> $options
     */
    public function match(Request $request, $pathOffset = null, array $options = [])
    {
        $match = parent::match($request, $pathOffset, $options);
        if (!UrlMap::isActive()) {
            return $match;
        }
        if ($match instanceof RouteMatch) {
            $slug = (string) $match->getParam(self::SLUG);
            if (UrlMap::prefixFor($slug) !== '/s/' . $slug || !UrlMap::isOnHomeHost($slug)) {
                $match->setParam(self::REDIRECT_FROM, $match->getLength());
            }
            return $match;
        }
        if (!method_exists($request, 'getUri')) {
            return null;
        }
        $path = (string) $request->getUri()->getPath();
        $offset = (int) $pathOffset;

        if (!UrlMap::onDedicatedHost()) {
            $bareMatch = $this->matchBare($path, $offset);
            if ($bareMatch !== null) {
                return $bareMatch;
            }
        }

        $slug = UrlMap::currentHostSite();
        if ($slug === null) {
            return null;
        }
        $rest = substr($path, $offset);
        if ($rest !== '' && $rest[0] !== '/') {
            return null;
        }
        // `/` is the site itself (Part then stops, the route may terminate);
        // anything longer is left whole to the child routes.
        return new RouteMatch(
            array_merge($this->defaults, [self::SLUG => $slug]),
            $rest === '/' ? 1 : 0
        );
    }

    /**
     * @param array<mixed> $params
     * @param array<mixed> $options
     * @return string
     */
    public function assemble(array $params = [], array $options = [])
    {
        $slug = $params[self::SLUG] ?? $this->defaults[self::SLUG] ?? null;
        if (!is_string($slug) || $slug === '' || !UrlMap::isActive()) {
            return parent::assemble($params, $options);
        }

        $prefix = UrlMap::prefixFor($slug);
        if ($prefix === '/s/' . $slug) {
            $path = parent::assemble($params, $options);
        } else {
            $this->assembledParams = [self::SLUG];
            $path = $prefix;
        }

        $host = UrlMap::linkHostFor($slug);
        if ($host !== null && isset($options['uri']) && $options['uri'] instanceof HttpUri) {
            $options['uri']->setScheme(UrlMap::scheme())->setHost($host)->setPort(UrlMap::port());
        }

        // A site at the root of its host: `/` alone, or nothing before a
        // child route's own leading slash.
        if ($path === '' && empty($options['has_child'])) {
            return '/';
        }
        return $path;
    }

    private function matchBare(string $path, int $offset): ?RouteMatch
    {
        $slugs = UrlMap::bareSlugs();
        if ($slugs === []) {
            return null;
        }
        $alternatives = implode('|', array_map(static fn (string $slug): string => preg_quote($slug, '#'), $slugs));
        if (preg_match('#\G/(' . $alternatives . ')(?=/|$)#D', $path, $parts, 0, $offset) !== 1) {
            return null;
        }
        return new RouteMatch(array_merge($this->defaults, [self::SLUG => $parts[1]]), strlen($parts[0]));
    }
}
