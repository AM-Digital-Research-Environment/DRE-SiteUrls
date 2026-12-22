<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Router\UrlMap;
use DRESiteUrls\Settings\Bootstrap;
use DRESiteUrls\View\Helper\Url;
use Laminas\View\Helper\ServerUrl;
use Laminas\View\Helper\Url as LaminasUrl;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\View\Helper\Url as OmekaUrl;

/**
 * The `url()` helper as Omeka builds it (Laminas' helper wrapped by Omeka's
 * delegator, then by this module's), with `serverUrl()` fixed to the primary
 * host as Omeka S 4.3's Server URL setting fixes it.
 */
final class UrlHelperTest extends RoutingTestCase
{
    private ServerUrl $serverUrl;

    private function helper(string $requestUrl): Url
    {
        $base = new LaminasUrl();
        $base->setRouter($this->router($requestUrl));
        $match = $this->match($requestUrl);
        if ($match !== null) {
            $base->setRouteMatch($match);
        }
        $helper = new Url(new OmekaUrl($base));

        $this->serverUrl = new ServerUrl();
        $this->serverUrl->setScheme('https')->setPort(443)->setHost(self::PRIMARY);
        $renderer = new PhpRenderer();
        $plugins = $renderer->getHelperPluginManager();
        $plugins->setAllowOverride(true);
        $plugins->setService(ServerUrl::class, $this->serverUrl);
        $helper->setView($renderer);
        return $helper;
    }

    public function testCanonicalLinksAcrossHostsAreNotDoubled(): void
    {
        $this->configure(self::RULES, self::PRIMARY);
        $url = $this->helper('https://data.example.org/');
        $item = ['controller' => 'item', 'id' => 5];

        self::assertSame('https://wm2w.example.org/item/5', $url('site/resource-id', ['site-slug' => 'world-making-on-two-wheels'] + $item, ['force_canonical' => true]));
        self::assertSame('https://data.example.org/amira/item/5', $url('site/resource-id', ['site-slug' => 'amira'] + $item, ['force_canonical' => true]));
        self::assertSame('https://data.example.org/s/icdl', $url('site', ['site-slug' => 'icdl'], ['force_canonical' => true]));
        self::assertSame('/amira/item/5', $url('site/resource-id', ['site-slug' => 'amira'] + $item));
        self::assertSame('https://data.example.org/admin', $url('admin', [], ['force_canonical' => true]));
    }

    public function testOnASitesHostServerUrlNamesThatHost(): void
    {
        $this->configure(self::RULES, self::WM2W);
        $url = $this->helper('https://wm2w.example.org/item/5');
        self::assertTrue(Bootstrap::pointServerUrl($this->serverUrl));

        self::assertSame('https://wm2w.example.org/item/5', $url('site/resource-id', ['site-slug' => 'world-making-on-two-wheels', 'controller' => 'item', 'id' => 5], ['force_canonical' => true]));
        self::assertSame('https://wm2w.example.org/page/about', $this->serverUrl->__invoke('/page/about'));
        // Links to the primary host's sites stay on the primary host.
        self::assertSame('https://data.example.org/amira', $url('site', ['site-slug' => 'amira'], ['force_canonical' => true]));
    }

    /** A record's JSON-LD `@id` is the same wherever the record is read. */
    public function testApiIdentifiersNameThePrimaryHostEverywhere(): void
    {
        $item = ['resource' => 'items', 'id' => 5];
        foreach ([self::PRIMARY, self::WM2W] as $host) {
            $this->configure(self::RULES, $host);
            $url = $this->helper('https://' . $host . '/item/5');
            Bootstrap::pointServerUrl($this->serverUrl);
            self::assertSame('https://data.example.org/api/items/5', $url('api/default', $item, ['force_canonical' => true]), $host);
            self::assertSame('https://data.example.org/api-context', $url('api-context', [], ['force_canonical' => true]), $host);
            // A script in the page calls the API on the page's own host.
            self::assertSame('/api/items/5', $url('api/default', $item), $host);
        }
    }

    public function testServerUrlIsLeftAloneOffASitesHost(): void
    {
        $this->configure(self::RULES, self::PRIMARY);
        $this->helper('https://data.example.org/');
        self::assertFalse(Bootstrap::pointServerUrl($this->serverUrl));

        // A forged or unknown Host keeps the Server URL setting's host.
        $this->configure(self::RULES, 'evil.example.net');
        self::assertFalse(Bootstrap::pointServerUrl($this->serverUrl));
        self::assertSame('https://data.example.org/x', $this->serverUrl->__invoke('/x'));
    }

    public function testALocalPortSurvives(): void
    {
        UrlMap::configure(['world-making-on-two-wheels' => ['host' => 'wm2w.localhost']], 'localhost', 'wm2w.localhost', 'http', 8080);
        $this->helper('http://wm2w.localhost:8080/');
        self::assertTrue(Bootstrap::pointServerUrl($this->serverUrl));
        self::assertSame('http://wm2w.localhost:8080/item/5', $this->serverUrl->__invoke('/item/5'));
    }

    /**
     * Internationalisation links a page to its translation with the current
     * route and another site-slug: `url(null, ['site-slug' => …], …, true)`.
     */
    public function testLanguageSwitcherLinksReachTheOtherSitesAddress(): void
    {
        $rules = ['amira' => ['bare' => true], 'amira-fr' => ['bare' => true]];
        $this->configure($rules, self::PRIMARY);
        $url = $this->helper('https://data.example.org/amira/item/5');
        self::assertSame('/amira-fr/item/5', $url(null, ['site-slug' => 'amira-fr'], [], true));
        self::assertSame('/amira-fr/item/5?q=x', $url(null, ['site-slug' => 'amira-fr'], ['query' => ['q' => 'x']], true));
        $url = $this->helper('https://data.example.org/amira-fr/page/about');
        self::assertSame('/amira/page/about', $url(null, ['site-slug' => 'amira'], [], true));

        // The French site before it has a rule, or while it is private.
        $this->configure(['amira' => ['bare' => true]], self::PRIMARY);
        $url = $this->helper('https://data.example.org/amira/item/5');
        self::assertSame('/s/amira-fr/item/5', $url(null, ['site-slug' => 'amira-fr'], [], true));

        // The French site on a host of its own, and back.
        $rules = ['amira' => ['bare' => true], 'amira-fr' => ['host' => 'fr.example.org']];
        $this->configure($rules, self::PRIMARY);
        $url = $this->helper('https://data.example.org/amira/item/5');
        self::assertSame('https://fr.example.org/item/5', $url(null, ['site-slug' => 'amira-fr'], [], true));
        $this->configure($rules, 'fr.example.org');
        $url = $this->helper('https://fr.example.org/item/5');
        self::assertSame('https://data.example.org/amira/item/5', $url(null, ['site-slug' => 'amira'], [], true));
    }

    public function testWithoutRulesTheHelperIsOmekas(): void
    {
        $url = $this->helper('https://data.example.org/');
        self::assertSame('https://data.example.org/s/amira/item/5', $url('site/resource-id', ['site-slug' => 'amira', 'controller' => 'item', 'id' => 5], ['force_canonical' => true]));
        self::assertSame('/s/amira', $url('site', ['site-slug' => 'amira']));
    }
}
