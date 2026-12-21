<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Router\SiteRoute;
use DRESiteUrls\Router\UrlMap;
use Laminas\Http\Request;
use Laminas\Router\Http\RouteMatch;
use Laminas\Router\Http\TreeRouteStack;
use Laminas\Uri\Http as HttpUri;
use PHPUnit\Framework\TestCase;

/**
 * A router built as Omeka builds its own: core's route configuration from
 * the Omeka tree, the module's `type` merged over `site`, and two top-level
 * routes of other modules (DRE Search's API, DRE SEO's robots.txt) added
 * after core's, as module configuration is.
 */
abstract class RoutingTestCase extends TestCase
{
    public const PRIMARY = 'data.example.org';
    public const WM2W = 'wm2w.example.org';

    /** Rules used by most tests: wm2w on its own host, amira bare, icdl as in core. */
    protected const RULES = [
        'world-making-on-two-wheels' => ['host' => self::WM2W, 'bare' => false],
        'amira' => ['host' => null, 'bare' => true],
    ];

    protected function tearDown(): void
    {
        UrlMap::reset();
    }

    /**
     * @param array<string, array{host?: ?string, bare?: bool}> $rules
     */
    protected function configure(array $rules, ?string $currentHost, ?int $port = null): void
    {
        UrlMap::configure($rules, self::PRIMARY, $currentHost, 'https', $port, '', 302);
    }

    protected function router(string $requestUrl): TreeRouteStack
    {
        $config = require DRE_SITE_URLS_OMEKA_PATH . '/application/config/routes.config.php';
        $routes = $config['router']['routes'];
        $routes = array_replace_recursive($routes, (require dirname(__DIR__, 2) . '/config/module.config.php')['router']['routes']);
        $routes['dre-search-api'] = [
            'type' => \Laminas\Router\Http\Segment::class,
            'options' => [
                'route' => '/dre-search/api/:action',
                'defaults' => ['controller' => 'DRESearch\Controller\Api'],
            ],
        ];
        $routes['dre-seo-robots'] = [
            'type' => \Laminas\Router\Http\Literal::class,
            'options' => [
                'route' => '/robots.txt',
                'defaults' => ['controller' => 'DRESeo\Controller\Sitemap', 'action' => 'robots'],
            ],
        ];
        self::assertSame(SiteRoute::class, $routes['site']['type']);
        $router = TreeRouteStack::factory(['routes' => $routes]);
        $router->setRequestUri(new HttpUri($requestUrl));
        $router->setBaseUrl('');
        return $router;
    }

    protected function match(string $url): ?RouteMatch
    {
        $request = new Request();
        $request->setUri($url);
        $match = $this->router($url)->match($request);
        return $match instanceof RouteMatch ? $match : null;
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function assemble(string $fromUrl, string $name, array $params, bool $canonical = false): string
    {
        return (string) $this->router($fromUrl)->assemble($params, ['name' => $name, 'force_canonical' => $canonical]);
    }
}
