<?php
declare(strict_types=1);

namespace DRESiteUrls\Mvc;

use DRESiteUrls\Router\SiteRoute;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\Request as HttpRequest;
use Laminas\Http\Response as HttpResponse;
use Laminas\Mvc\MvcEvent;

/**
 * Sends a public request to the one address its page has.
 *
 * Two cases, both GET and HEAD only (a form posted to an old address is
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
        $match = $event->getRouter()->match($request);
        if ($match === null) {
            return null;
        }
        $uri = $request->getUri();
        $target = self::target(
            (string) $uri->getPath(),
            (string) $uri->getQuery(),
            (string) $match->getMatchedRouteName(),
            $match->getParams()
        );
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
