<?php
declare(strict_types=1);

namespace DRESiteUrls;

use DRESiteUrls\Mvc\RedirectListener;
use DRESiteUrls\Router\UrlMap;
use DRESiteUrls\Settings\Bootstrap;
use DRESiteUrls\Settings\FormView;
use DRESiteUrls\Settings\Rules;
use Laminas\EventManager\Event;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\Http\Request as HttpRequest;
use Laminas\Mvc\Controller\AbstractController;
use Laminas\Mvc\MvcEvent;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Module\AbstractModule;

/**
 * Wiring only. The route is {@see Router\SiteRoute}, the rules
 * {@see Router\UrlMap} (filled by {@see Settings\Bootstrap}), the redirects
 * {@see Mvc\RedirectListener}, and the contract for other modules
 * {@see SiteUrls}.
 */
class Module extends AbstractModule
{
    /** JSON-LD key added to every site in the REST API: its public base URL. */
    public const JSON_URL_KEY = 'o-module-dre-site-urls:url';

    /**
     * The setting that holds the rules; {@see Settings\Rules::SETTING} is the
     * same name (a test holds them equal). Repeated here because install()
     * and uninstall() run while the module is not active, when Omeka has not
     * yet made its src/ classes autoloadable.
     */
    public const SETTING = 'dre_site_urls';

    /** @var array<string, mixed>|null The form as sent, when it was refused. */
    private ?array $refusedInput = null;

    /** @var list<array{0: string, 1: list<string>, 2: int|string}> Why it was refused. */
    private array $refusedErrors = [];

    /** @return array<string, mixed> */
    public function getConfig()
    {
        return include __DIR__ . '/config/module.config.php';
    }

    public function onBootstrap(MvcEvent $event): void
    {
        parent::onBootstrap($event);
        $services = $this->getServiceLocator();
        Bootstrap::configure($services, $event->getRequest());
        if (UrlMap::onDedicatedHost()) {
            Bootstrap::pointServerUrl($services->get('ViewHelperManager')->get('ServerUrl'));
        }
        // Before core's route listeners, all at priority 1: on a site's host
        // they would send /admin/item?page=3 to a bare /login, and answer a
        // private site's old address with a 404, before this one ran.
        // Returning a response from a route listener ends the request.
        $event->getApplication()->getEventManager()->attach(
            MvcEvent::EVENT_ROUTE,
            [RedirectListener::class, 'onRoute'],
            RedirectListener::PRIORITY
        );
    }

    /*
     * install(), upgrade() and uninstall() run while the module is inactive:
     * Omeka has loaded this file but autoloads src/ only for active modules,
     * so nothing here may use a DRESiteUrls\ class (v0.1.0 did, and could not
     * be installed). tests/Unit/LifecycleTest.php runs them that way.
     *
     * Install writes nothing: a missing setting reads as the rules switched
     * off, which is how the module starts.
     */
    public function install(ServiceLocatorInterface $services): void
    {
    }

    public function uninstall(ServiceLocatorInterface $services): void
    {
        $services->get('Omeka\Settings')->delete(self::SETTING);
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager): void
    {
        $sharedEventManager->attach(
            SiteRepresentation::class,
            'rep.resource.json',
            [$this, 'addSiteUrlToJson']
        );
    }

    /**
     * Gives every site in the REST API its public base URL, so that clients
     * outside Omeka (the AMIRA MCP server, scripts) never build
     * `/s/<slug>` themselves.
     *
     * @param Event<object, array<string, mixed>> $event
     */
    public function addSiteUrlToJson(Event $event): void
    {
        $site = $event->getTarget();
        if (!$site instanceof SiteRepresentation) {
            return;
        }
        $jsonLd = $event->getParam('jsonLd');
        if (!is_array($jsonLd)) {
            return;
        }
        $jsonLd[self::JSON_URL_KEY] = self::publicUrl($site);
        $event->setParam('jsonLd', $jsonLd);
    }

    public function getConfigForm(PhpRenderer $renderer)
    {
        $services = $this->getServiceLocator();
        $settings = $services->get('Omeka\Settings');
        $stored = $settings->get(Rules::SETTING);
        $reserved = $this->reservedSegments();
        $currentHost = $this->currentHost();

        $sites = [];
        foreach ($services->get('Omeka\ApiManager')->search('sites', ['sort_by' => 'title'])->getContent() as $site) {
            $sites[] = [
                'id' => $site->id(),
                'title' => (string) $site->title(),
                'slug' => $site->slug(),
                'isPublic' => (bool) $site->isPublic(),
                'isReserved' => Rules::isReserved($site->slug(), $reserved),
                'address' => self::publicUrl($site),
                'state' => FormView::state($stored, $site->id(), $site->slug(), (bool) $site->isPublic(), $reserved),
            ];
        }
        // Omeka S 4.3 added the Server URL setting; before it, there is nothing to compare.
        $hasServerUrl = version_compare((string) $settings->get('version'), '4.3.0', '>=');
        $errors = [];
        foreach ($this->refusedErrors as [$format, $arguments, $field]) {
            $errors[$field][] = $this->message($format, $arguments);
        }

        return $renderer->render('dre-site-urls/config-form', [
            'values' => FormView::values($stored, $this->refusedInput),
            'sites' => $sites,
            'warnings' => array_map(
                fn (array $warning): string => $this->message(...$warning),
                FormView::warnings($stored, $hasServerUrl ? (string) $settings->get('server_url') : null, $currentHost)
            ),
            'errors' => $errors,
            'currentHost' => $currentHost,
        ]);
    }

    public function handleConfigForm(AbstractController $controller)
    {
        $services = $this->getServiceLocator();
        $input = $controller->params()->fromPost();
        $input = is_array($input) ? $input : [];

        [$settings, $errors] = Rules::fromInput(
            $input,
            Bootstrap::sites($services->get('Omeka\Connection')),
            $this->reservedSegments(),
            $this->currentHost()
        );
        if ($errors !== []) {
            // Omeka shows the form again in this same request.
            $this->refusedInput = $input;
            $this->refusedErrors = $errors;
            foreach ($errors as [$format, $arguments]) {
                $controller->messenger()->addError($this->message($format, $arguments));
            }
            return false;
        }
        $services->get('Omeka\Settings')->set(Rules::SETTING, $settings);
        return true;
    }

    /** A site's public base URL, absolute, whether or not the rules apply. */
    private static function publicUrl(SiteRepresentation $site): string
    {
        return UrlMap::isActive() ? UrlMap::siteBase($site->slug(), true) : (string) $site->siteUrl(null, true);
    }

    /** @return list<string> */
    private function reservedSegments(): array
    {
        return Rules::reservedSegments($this->getServiceLocator()->get('Config')['router']['routes'] ?? []);
    }

    private function currentHost(): string
    {
        $request = $this->getServiceLocator()->get('Request');
        return $request instanceof HttpRequest ? (string) $request->getUri()->getHost() : '';
    }

    /** @param list<string> $arguments */
    private function message(string $format, array $arguments): string
    {
        return vsprintf($this->getServiceLocator()->get('MvcTranslator')->translate($format), $arguments);
    }
}
