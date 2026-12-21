<?php
declare(strict_types=1);

namespace DRESiteUrls\Router;

use Laminas\Router\Exception\InvalidArgumentException;
use Laminas\Router\Http\RouteInterface;
use Laminas\Router\Http\RouteMatch;
use Laminas\Router\Http\Segment;
use Laminas\Stdlib\ArrayUtils;
use Laminas\Stdlib\RequestInterface as Request;
use Laminas\Uri\Http as HttpUri;
use Traversable;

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
 *
 * Core's own `/s/:site-slug` is a Laminas Segment this route holds and
 * delegates to, rather than extends: laminas-router 3.19 (Omeka S 4.3) marks
 * Segment `@final`, and a later release may make that real.
 */
final class SiteRoute implements RouteInterface
{
    /** Route-match parameter: length of a non-canonical prefix the request used. */
    public const REDIRECT_FROM = '__DRESITEURLS_REDIRECT_FROM__';

    private const SLUG = 'site-slug';

    private Segment $segment;

    /** @var array<string, mixed> */
    private array $defaults;

    /** @var list<string> */
    private array $assembledParams = [];

    /**
     * @param array<string, string> $constraints
     * @param array<string, mixed> $defaults
     */
    public function __construct(string $route, array $constraints = [], array $defaults = [])
    {
        $this->segment = new Segment($route, $constraints, $defaults);
        $this->defaults = $defaults;
    }

    /**
     * Built from the route's configuration, as Segment::factory() is.
     *
     * @param iterable<string, mixed>|mixed $options
     * @return self
     */
    public static function factory($options = [])
    {
        if ($options instanceof Traversable) {
            $options = ArrayUtils::iteratorToArray($options);
        }
        if (!is_array($options) || !isset($options['route']) || !is_string($options['route'])) {
            throw new InvalidArgumentException(sprintf('%s expects an options array with a "route"', __METHOD__));
        }
        return new self(
            $options['route'],
            is_array($options['constraints'] ?? null) ? $options['constraints'] : [],
            is_array($options['defaults'] ?? null) ? $options['defaults'] : []
        );
    }

    /** @return list<string> */
    public function getAssembledParams()
    {
        return $this->assembledParams;
    }

    /**
     * Laminas' Part route passes an int offset (0 when the stack has no base
     * URL); a route matched on its own gets null, as with Segment. Typed
     * mixed because Segment's own docblock for it differs between the
     * laminas-router releases of Omeka S 4.2 and 4.3.
     *
     * @param mixed $pathOffset
     * @param array<mixed> $options
     * @return RouteMatch|null
     */
    public function match(Request $request, $pathOffset = null, array $options = [])
    {
        $match = $this->segment->match($request, $pathOffset, $options);
        if (!$match instanceof RouteMatch) {
            $match = null;
        }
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
            return $this->assembleCore($params, $options);
        }

        $prefix = UrlMap::prefixFor($slug);
        if ($prefix === '/s/' . $slug) {
            $path = $this->assembleCore($params, $options);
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

    /**
     * @param array<mixed> $params
     * @param array<mixed> $options
     */
    private function assembleCore(array $params, array $options): string
    {
        $path = (string) $this->segment->assemble($params, $options);
        $this->assembledParams = array_values(array_map('strval', $this->segment->getAssembledParams()));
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
