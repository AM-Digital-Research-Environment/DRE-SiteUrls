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

    public function testWithoutRulesTheHelperIsOmekas(): void
    {
        $url = $this->helper('https://data.example.org/');
        self::assertSame('https://data.example.org/s/amira/item/5', $url('site/resource-id', ['site-slug' => 'amira', 'controller' => 'item', 'id' => 5], ['force_canonical' => true]));
        self::assertSame('/s/amira', $url('site', ['site-slug' => 'amira']));
    }
}
