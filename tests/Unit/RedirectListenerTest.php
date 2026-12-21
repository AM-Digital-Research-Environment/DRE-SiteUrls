<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Mvc\RedirectListener;
use DRESiteUrls\Router\SiteRoute;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\MvcEvent;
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

    public function testOnlyGetAndHeadAreRedirected(): void
    {
        $this->configure(self::RULES, self::PRIMARY);
        $url = 'https://data.example.org/s/amira/item/5';
        $match = $this->match($url);
        self::assertNotNull($match);

        foreach (['GET' => 302, 'HEAD' => 302, 'POST' => null] as $method => $status) {
            $request = new Request();
            $request->setMethod($method);
            $request->setUri($url);
            $event = new MvcEvent();
            $event->setRequest($request);
            $event->setResponse(new Response());
            $event->setRouteMatch($match);
            $response = RedirectListener::onRoute($event);
            if ($status === null) {
                self::assertNull($response, $method);
                continue;
            }
            self::assertInstanceOf(Response::class, $response);
            self::assertSame($status, $response->getStatusCode());
            $location = $response->getHeaders()->get('Location');
            self::assertNotFalse($location);
            self::assertSame('https://data.example.org/amira/item/5', $location->getFieldValue());
        }
    }

    public function testThePermanentStatusIsASetting(): void
    {
        UrlMap::configure(self::RULES, self::PRIMARY, self::PRIMARY, 'https', null, '', 301);
        $match = $this->match('https://data.example.org/s/amira');
        self::assertNotNull($match);
        $request = new Request();
        $request->setUri('https://data.example.org/s/amira');
        $event = new MvcEvent();
        $event->setRequest($request);
        $event->setResponse(new Response());
        $event->setRouteMatch($match);
        $response = RedirectListener::onRoute($event);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(301, $response->getStatusCode());
    }

    public function testNothingIsRedirectedWithoutRules(): void
    {
        $match = $this->match('https://data.example.org/s/amira/item/5');
        self::assertNotNull($match);
        self::assertNull($match->getParam(SiteRoute::REDIRECT_FROM));
        self::assertNull(RedirectListener::target('/s/amira/item/5', '', 'site/resource-id', $match->getParams()));
    }
}
