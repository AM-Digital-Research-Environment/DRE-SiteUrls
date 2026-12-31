<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Mvc\RedirectListener;
use DRESiteUrls\Router\SiteRoute;
use DRESiteUrls\Router\UrlMap;
use Laminas\EventManager\EventManager;
use Laminas\Http\Header\HeaderInterface;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\MvcEvent;
use Laminas\Mvc\RouteListener;
use PHPUnit\Framework\Attributes\DataProvider;

final class RedirectListenerTest extends RoutingTestCase
{
    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function requests(): iterable
    {
        yield 'own-host site on the primary host' => [self::PRIMARY, 'https://data.example.org/s/world-making-on-two-wheels/item/5?page=2&sort_by=title', 'https://wm2w.example.org/item/5?page=2&sort_by=title'];
        yield 'own-host site home on the primary host' => [self::PRIMARY, 'https://data.example.org/s/world-making-on-two-wheels', 'https://wm2w.example.org/'];
        yield 'own site under /s/ on its host' => [self::WM2W, 'https://wm2w.example.org/s/world-making-on-two-wheels/page/about', 'https://wm2w.example.org/page/about'];
        yield 'bare site under /s/' => [self::PRIMARY, 'https://data.example.org/s/amira/item/5', 'https://data.example.org/amira/item/5'];
        yield 'bare site home under /s/' => [self::PRIMARY, 'https://data.example.org/s/amira', 'https://data.example.org/amira'];
        yield 'core site on another site\'s host' => [self::WM2W, 'https://wm2w.example.org/s/icdl/item/1', 'https://data.example.org/s/icdl/item/1'];
        yield 'admin on a site\'s host' => [self::WM2W, 'https://wm2w.example.org/admin/item?page=3', 'https://data.example.org/admin/item?page=3'];
        yield 'login on a site\'s host' => [self::WM2W, 'https://wm2w.example.org/login', 'https://data.example.org/login'];
        yield 'canonical own host' => [self::WM2W, 'https://wm2w.example.org/item/5', null];
        yield 'canonical bare' => [self::PRIMARY, 'https://data.example.org/amira/item/5', null];
        yield 'core site' => [self::PRIMARY, 'https://data.example.org/s/icdl/item/1', null];
        yield 'api on a site\'s host' => [self::WM2W, 'https://wm2w.example.org/api/items', null];
        yield 'admin on the primary host' => [self::PRIMARY, 'https://data.example.org/admin', null];
        yield 'unknown host, core site' => ['web', 'http://web/s/icdl/item/1', null];
    }

    #[DataProvider('requests')]
    public function testTarget(string $host, string $url, ?string $expected): void
    {
        $this->configure(self::RULES, $host);
        $match = $this->match($url);
        self::assertNotNull($match, $url);
        $parts = parse_url($url);
        self::assertSame($expected, RedirectListener::target(
            (string) ($parts['path'] ?? '/'),
            (string) ($parts['query'] ?? ''),
            (string) $match->getMatchedRouteName(),
            $match->getParams()
        ));
    }

    private function event(string $url, string $method = 'GET'): MvcEvent
    {
        $request = new Request();
        $request->setMethod($method);
        $request->setUri($url);
        $event = new MvcEvent();
        $event->setRequest($request);
        $event->setResponse(new Response());
        $event->setRouter($this->router($url));
        return $event;
    }

    public function testOnlyGetAndHeadAreRedirected(): void
    {
        $this->configure(self::RULES, self::PRIMARY);
        foreach (['GET' => 302, 'HEAD' => 302, 'POST' => null] as $method => $status) {
            $response = RedirectListener::onRoute($this->event('https://data.example.org/s/amira/item/5', $method));
            if ($status === null) {
                self::assertNull($response, $method);
                continue;
            }
            self::assertInstanceOf(Response::class, $response);
            self::assertSame($status, $response->getStatusCode());
            self::assertSame('https://data.example.org/amira/item/5', self::location($response));
        }
    }

    public function testThePermanentStatusIsASetting(): void
    {
        UrlMap::configure(self::RULES, self::PRIMARY, self::PRIMARY, 'https', null, '', 301);
        $response = RedirectListener::onRoute($this->event('https://data.example.org/s/amira'));
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(301, $response->getStatusCode());
    }

    public function testARequestNoRouteMatchesIsLeftToOmeka(): void
    {
        $this->configure(self::RULES, self::PRIMARY);
        self::assertNull(RedirectListener::onRoute($this->event('https://data.example.org/no/such/page/here')));
    }

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function closingSlashes(): iterable
    {
        yield 'a site\'s home' => [self::PRIMARY, 'https://data.example.org/amira/', 'https://data.example.org/amira'];
        yield 'more than one' => [self::PRIMARY, 'https://data.example.org/amira//', 'https://data.example.org/amira'];
        yield 'the query stays' => [self::PRIMARY, 'https://data.example.org/amira/item/?page=2&q=a%2Fb', 'https://data.example.org/amira/item?page=2&q=a%2Fb'];
        yield 'a core site' => [self::PRIMARY, 'https://data.example.org/s/icdl/', 'https://data.example.org/s/icdl'];
        yield 'an old address in one hop' => [self::PRIMARY, 'https://data.example.org/s/amira/item/', 'https://data.example.org/amira/item'];
        yield 'an old address of a site with a host' => [self::PRIMARY, 'https://data.example.org/s/world-making-on-two-wheels/', 'https://wm2w.example.org/'];
        yield 'a page on a site\'s own host' => [self::WM2W, 'https://wm2w.example.org/item/5/?a=1', 'https://wm2w.example.org/item/5?a=1'];
        yield 'the root of a host' => [self::WM2W, 'https://wm2w.example.org/', null];
        yield 'the admin' => [self::PRIMARY, 'https://data.example.org/admin/', null];
        yield 'the API' => [self::PRIMARY, 'https://data.example.org/api/items/', null];
        yield 'another module\'s route' => [self::PRIMARY, 'https://data.example.org/robots.txt/', null];
        yield 'an address no route knows' => [self::PRIMARY, 'https://data.example.org/amira/no/such/page/', null];
        yield 'another host in the path' => [self::PRIMARY, 'https://data.example.org//evil.example/', null];
    }

    #[DataProvider('closingSlashes')]
    public function testAClosingSlashGoesToTheSitesPage(string $host, string $url, ?string $expected): void
    {
        $this->configure(self::RULES, $host);
        $response = RedirectListener::onRoute($this->event($url));
        self::assertSame($expected, $response === null ? null : self::location($response));
        self::assertNull(RedirectListener::onRoute($this->event($url, 'POST')));
    }

    /**
     * Omeka's own route listeners answer first at equal priority: for
     * /admin/item on a site's host that is a redirect to a bare /login, which
     * loses the page, and for a private site a 404. The listener has to run
     * before them, and so before the route is matched.
     */
    public function testItAnswersBeforeOmekasRouteListeners(): void
    {
        $this->configure(self::RULES, self::WM2W);
        $events = new EventManager();
        (new RouteListener())->attach($events);
        $events->attach(MvcEvent::EVENT_ROUTE, static function (): Response {
            self::fail('A core route listener ran first.');
        });
        $events->attach(MvcEvent::EVENT_ROUTE, [RedirectListener::class, 'onRoute'], RedirectListener::PRIORITY);

        $event = $this->event('https://wm2w.example.org/admin/item?page=3');
        $event->setName(MvcEvent::EVENT_ROUTE);
        $result = $events->triggerEventUntil(static fn (mixed $result): bool => $result instanceof Response, $event);
        self::assertTrue($result->stopped());
        $response = $result->last();
        self::assertInstanceOf(Response::class, $response);
        self::assertSame('https://data.example.org/admin/item?page=3', self::location($response));
    }

    private static function location(Response $response): string
    {
        $location = $response->getHeaders()->get('Location');
        self::assertInstanceOf(HeaderInterface::class, $location);
        return $location->getFieldValue();
    }

    public function testNothingIsRedirectedWithoutRules(): void
    {
        $match = $this->match('https://data.example.org/s/amira/item/5');
        self::assertNotNull($match);
        self::assertNull($match->getParam(SiteRoute::REDIRECT_FROM));
        self::assertNull(RedirectListener::target('/s/amira/item/5', '', 'site/resource-id', $match->getParams()));
    }
}
