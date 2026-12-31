<?php
declare(strict_types=1);

namespace DRESiteUrls\Mvc;

use DRESiteUrls\Router\SiteRoute;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\Request as HttpRequest;
use Laminas\Http\Response as HttpResponse;
use Laminas\Mvc\MvcEvent;
use Laminas\Router\RouteMatch;

/**
 * Sends a public request to the one address its page has.
 *
 * Three cases, all GET and HEAD only (a form posted to an old address is
 * served there, as before):
 *
 * - The site route matched a prefix that is not the site's canonical one, or
 *   on the wrong host ({@see SiteRoute::REDIRECT_FROM}): the prefix is cut
 *   out of the path as it arrived and replaced by the canonical base, and the
 *   rest of the path and the query string are kept byte for byte, so other
 *   modules' child routes need not survive a match-then-assemble round trip.
 *   `data…/s/world-making-on-two-wheels/item/5?page=2` goes to
 *   `wm2w…/item/5?page=2`.
 * - On a site's own host, the routes that belong to the primary host
 *   ({@see self::PRIMARY_ONLY_ROUTES}: the admin, logging in and out, the
 *   installer) go there, path and query unchanged. Login cookies are
 *   host-only, so editors keep working on the primary host and a site's
 *   host is public reading only. The REST API is deliberately not on the
 *   list: it answers anonymous reads the same on every host, and scripts in
 *   a site's pages may call it relative to the page.
 *
 * And a third, for addresses typed or linked with a slash at the end: core's
 * routes know none, so `/amira/` is a bare 404. When a site's page answers
 * without the slash, the request goes there, to its canonical address at once.
 *
 * The status is the module's setting: 302 while a mapping is being tried
 * (browsers cache a 301 for good), 301 once it is settled.
 */
final class RedirectListener
{
    /**
     * Ahead of Laminas' router and Omeka's route listeners, which all run at
     * priority 1, so this listener matches the route itself.
     */
    public const PRIORITY = 2;

    /** Top-level routes a site's own host never serves. */
    public const PRIMARY_ONLY_ROUTES = [
        'admin',
        'login',
        'logout',
        'create-password',
        'forgot-password',
        'maintenance',
        'migrate',
        'install',
    ];

    public static function onRoute(MvcEvent $event): ?HttpResponse
    {
        if (!UrlMap::isActive()) {
            return null;
        }
        $request = $event->getRequest();
        if (!$request instanceof HttpRequest || !($request->isGet() || $request->isHead())) {
            return null;
        }
        $path = (string) $request->getUri()->getPath();
        $query = (string) $request->getUri()->getQuery();
        $match = $event->getRouter()->match($request);
        $withoutSlash = null;
        if ($match === null) {
            $path = rtrim($path, '/');
            $match = self::siteMatch($event, $request, $path);
            if ($match === null) {
                return null;
            }
            $withoutSlash = UrlMap::origin((string) UrlMap::currentHost())
                . $path . ($query !== '' ? '?' . $query : '');
        }
        $target = self::target(
            $path,
            $query,
            (string) $match->getMatchedRouteName(),
            $match->getParams()
        ) ?? $withoutSlash;
        if ($target === null) {
            return null;
        }
        $response = $event->getResponse();
        if (!$response instanceof HttpResponse) {
            $response = new HttpResponse();
        }
        $response->setStatusCode(UrlMap::redirectStatus());
        $response->getHeaders()->addHeaderLine('Location', $target);
        return $response;
    }

    /**
     * What a site's page at $path would match, or null when there is none.
     * Only a site's: the admin, the API, files and addresses no route knows
     * keep Omeka's own answer.
     */
    private static function siteMatch(MvcEvent $event, HttpRequest $request, string $path): ?RouteMatch
    {
        if ($path === '' || $path === (string) $request->getUri()->getPath()) {
            return null;
        }
        $probe = clone $request;
        $uri = clone $request->getUri();
        $uri->setPath($path);
        $probe->setUri($uri);
        $match = $event->getRouter()->match($probe);
        return $match instanceof RouteMatch && $match->getParam('__SITE__') ? $match : null;
    }

    /**
     * The URL to redirect to, or null to serve the request as it is.
     *
     * @param array<string, mixed> $params The route match's parameters.
     */
    public static function target(string $path, string $query, string $routeName, array $params): ?string
    {
        $suffix = $query !== '' ? '?' . $query : '';

        $from = $params[SiteRoute::REDIRECT_FROM] ?? null;
        $slug = $params['site-slug'] ?? null;
        if (is_int($from) && is_string($slug) && $slug !== '') {
            $rest = (string) substr($path, strlen(UrlMap::basePath()) + $from);
            $base = UrlMap::siteBase($slug, true);
            if ($rest !== '') {
                // A root-hosted site's base already ends in its slash.
                $base = rtrim($base, '/');
            }
            return $base . $rest . $suffix;
        }

        $primary = UrlMap::primaryHost();
        if ($primary !== null && UrlMap::onDedicatedHost()) {
            $top = explode('/', $routeName, 2)[0];
            if (in_array($top, self::PRIMARY_ONLY_ROUTES, true)) {
                return UrlMap::origin($primary) . $path . $suffix;
            }
        }
        return null;
    }
}
