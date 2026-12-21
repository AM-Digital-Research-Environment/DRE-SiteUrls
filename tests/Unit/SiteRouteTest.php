<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Router\SiteRoute;
use DRESiteUrls\Router\UrlMap;
use PHPUnit\Framework\Attributes\DataProvider;

final class SiteRouteTest extends RoutingTestCase
{
    public function testWithoutRulesTheRouteIsCore(): void
    {
        $match = $this->match('https://data.example.org/s/amira/item/5');
        self::assertNotNull($match);
        self::assertSame('site/resource-id', $match->getMatchedRouteName());
        self::assertSame('amira', $match->getParam('site-slug'));
        self::assertNull($match->getParam(SiteRoute::REDIRECT_FROM));
        self::assertNull($this->match('https://data.example.org/amira/item/5'));
        self::assertSame('/s/amira/item/5', $this->assemble('https://data.example.org/', 'site/resource-id', ['site-slug' => 'amira', 'controller' => 'item', 'id' => 5]));
    }

    /**
     * @return iterable<string, array{string, string, ?string, array<string, mixed>}>
     */
    public static function ownHostRequests(): iterable
    {
        yield 'home' => ['https://wm2w.example.org/', 'site', 'world-making-on-two-wheels', []];
        yield 'item' => ['https://wm2w.example.org/item/5', 'site/resource-id', 'world-making-on-two-wheels', ['controller' => 'item', 'id' => '5']];
        yield 'browse' => ['https://wm2w.example.org/item', 'site/resource', 'world-making-on-two-wheels', ['controller' => 'item', 'action' => 'browse']];
        yield 'page' => ['https://wm2w.example.org/page/about', 'site/page', 'world-making-on-two-wheels', ['page-slug' => 'about']];
        yield 'admin stays admin' => ['https://wm2w.example.org/admin', 'admin', null, []];
        yield 'api stays api' => ['https://wm2w.example.org/api/items', 'api/default', null, []];
        yield 'module route wins' => ['https://wm2w.example.org/dre-search/api/search', 'dre-search-api', null, []];
        yield 'robots.txt wins' => ['https://wm2w.example.org/robots.txt', 'dre-seo-robots', null, []];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('ownHostRequests')]
    public function testASiteIsServedAtTheRootOfItsHost(string $url, string $route, ?string $slug, array $params): void
    {
        $this->configure(self::RULES, self::WM2W);
        $match = $this->match($url);
        self::assertNotNull($match, $url);
        self::assertSame($route, $match->getMatchedRouteName());
        self::assertSame($slug, $match->getParam('site-slug'));
        foreach ($params as $name => $value) {
            self::assertSame($value, $match->getParam($name), $name);
        }
        self::assertNull($match->getParam(SiteRoute::REDIRECT_FROM));
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function nonCanonicalRequests(): iterable
    {
        yield 'own site under /s/ on its host' => [self::WM2W, 'https://wm2w.example.org/s/world-making-on-two-wheels/item/5', strlen('/s/world-making-on-two-wheels'), 'world-making-on-two-wheels'];
        yield 'own-host site on the primary host' => [self::PRIMARY, 'https://data.example.org/s/world-making-on-two-wheels/page/about', strlen('/s/world-making-on-two-wheels'), 'world-making-on-two-wheels'];
        yield 'bare site under /s/' => [self::PRIMARY, 'https://data.example.org/s/amira/item/5', strlen('/s/amira'), 'amira'];
        yield 'core site on another site\'s host' => [self::WM2W, 'https://wm2w.example.org/s/icdl/item/1', strlen('/s/icdl'), 'icdl'];
    }

    #[DataProvider('nonCanonicalRequests')]
    public function testAnOldAddressIsMarkedForRedirect(string $host, string $url, int $prefixLength, string $slug): void
    {
        $this->configure(self::RULES, $host);
        $match = $this->match($url);
        self::assertNotNull($match, $url);
        self::assertSame($slug, $match->getParam('site-slug'));
        self::assertSame($prefixLength, $match->getParam(SiteRoute::REDIRECT_FROM));
    }

    public function testBareAndCoreSitesOnThePrimaryHost(): void
    {
        $this->configure(self::RULES, self::PRIMARY);

        $bare = $this->match('https://data.example.org/amira/item/5');
        self::assertNotNull($bare);
        self::assertSame('site/resource-id', $bare->getMatchedRouteName());
        self::assertSame('amira', $bare->getParam('site-slug'));
        self::assertNull($bare->getParam(SiteRoute::REDIRECT_FROM));

        $core = $this->match('https://data.example.org/s/icdl/item/1');
        self::assertNotNull($core);
        self::assertSame('icdl', $core->getParam('site-slug'));
        self::assertNull($core->getParam(SiteRoute::REDIRECT_FROM));

        // `/` on the primary host is still core's `top` when no site has it.
        $top = $this->match('https://data.example.org/');
        self::assertNotNull($top);
        self::assertSame('top', $top->getMatchedRouteName());
    }

    public function testABareSlugIsNotServedOnAnotherSitesHost(): void
    {
        $this->configure(self::RULES, self::WM2W);
        $match = $this->match('https://wm2w.example.org/amira/item/5');
        // Bare slugs belong to the primary host: on wm2w's host the path is
        // wm2w's own and matches none of its routes (a 404), never AMIRA's item.
        self::assertNull($match);

        $page = $this->match('https://wm2w.example.org/amira');
        self::assertNotNull($page);
        self::assertSame('world-making-on-two-wheels', $page->getParam('site-slug'));
    }

    public function testASiteAtTheRootOfThePrimaryHost(): void
    {
        $rules = ['amira' => ['host' => self::PRIMARY, 'bare' => false], 'icdl' => ['host' => null, 'bare' => true]];
        $this->configure($rules, self::PRIMARY);

        $home = $this->match('https://data.example.org/');
        self::assertNotNull($home);
        self::assertSame('site', $home->getMatchedRouteName());
        self::assertSame('amira', $home->getParam('site-slug'));

        $item = $this->match('https://data.example.org/item/5');
        self::assertNotNull($item);
        self::assertSame('amira', $item->getParam('site-slug'));

        $icdl = $this->match('https://data.example.org/icdl/item/1');
        self::assertNotNull($icdl);
        self::assertSame('icdl', $icdl->getParam('site-slug'));

        $admin = $this->match('https://data.example.org/admin/item');
        self::assertNotNull($admin);
        self::assertSame('admin/default', $admin->getMatchedRouteName());

        self::assertSame('/item/5', $this->assemble('https://data.example.org/', 'site/resource-id', ['site-slug' => 'amira', 'controller' => 'item', 'id' => 5]));
        self::assertSame('/', $this->assemble('https://data.example.org/', 'site', ['site-slug' => 'amira']));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function links(): iterable
    {
        $item = ['controller' => 'item', 'id' => 5];
        yield 'own site, from its host' => [self::WM2W, 'site/resource-id', ['site-slug' => 'world-making-on-two-wheels'] + $item, '/item/5'];
        yield 'own site home, from its host' => [self::WM2W, 'site', ['site-slug' => 'world-making-on-two-wheels'], '/'];
        yield 'own site, from the primary host' => [self::PRIMARY, 'site/page', ['site-slug' => 'world-making-on-two-wheels', 'page-slug' => 'about'], 'https://wm2w.example.org/page/about'];
        yield 'bare site, from the primary host' => [self::PRIMARY, 'site/resource-id', ['site-slug' => 'amira'] + $item, '/amira/item/5'];
        yield 'bare site, from another site\'s host' => [self::WM2W, 'site/resource-id', ['site-slug' => 'amira'] + $item, 'https://data.example.org/amira/item/5'];
        yield 'core site, from another site\'s host' => [self::WM2W, 'site', ['site-slug' => 'icdl'], 'https://data.example.org/s/icdl'];
        yield 'core site, from the primary host' => [self::PRIMARY, 'site', ['site-slug' => 'icdl'], '/s/icdl'];
        yield 'own site, from an unknown host' => ['web', 'site', ['site-slug' => 'world-making-on-two-wheels'], 'https://wm2w.example.org/'];
        yield 'bare site, from an unknown host' => ['web', 'site', ['site-slug' => 'amira'], '/amira'];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('links')]
    public function testLinksAreCanonicalAndAbsoluteAcrossHosts(string $host, string $route, array $params, string $expected): void
    {
        $this->configure(self::RULES, $host);
        self::assertSame($expected, $this->assemble('https://' . $host . '/', $route, $params));
    }

    public function testCanonicalLinksNameTheSitesHost(): void
    {
        $this->configure(self::RULES, self::PRIMARY);
        self::assertSame('https://wm2w.example.org/item/5', $this->assemble('https://data.example.org/', 'site/resource-id', ['site-slug' => 'world-making-on-two-wheels', 'controller' => 'item', 'id' => 5], true));
        self::assertSame('https://data.example.org/amira/item/5', $this->assemble('https://data.example.org/', 'site/resource-id', ['site-slug' => 'amira', 'controller' => 'item', 'id' => 5], true));
    }

    public function testALocalPortIsKeptAcrossHosts(): void
    {
        UrlMap::configure(['world-making-on-two-wheels' => ['host' => 'wm2w.localhost']], '127.0.0.1', '127.0.0.1', 'http', 8080);
        self::assertSame('http://wm2w.localhost:8080/item/5', $this->assemble('http://127.0.0.1:8080/', 'site/resource-id', ['site-slug' => 'world-making-on-two-wheels', 'controller' => 'item', 'id' => 5]));
    }
}
