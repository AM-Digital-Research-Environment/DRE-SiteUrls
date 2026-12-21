<?php
declare(strict_types=1);

namespace DRESiteUrls\View\Helper;

use Laminas\View\Helper\ServerUrl;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\View\Helper\Url as OmekaUrl;

/**
 * Omeka's `url()` helper, made safe for links that are already absolute.
 *
 * Omeka replaces Laminas' `force_canonical` with its own step: it builds the
 * URL without it, then prefixes `serverUrl()` (scheme and host from the
 * request, or from the Server URL setting since Omeka S 4.3). A link to a
 * site on another host is already absolute when the router returns it
 * ({@see \DRESiteUrls\Router\SiteRoute::assemble()}), and the prefix would
 * double it: `https://data…https://wm2w…/item/5`. This helper keeps an
 * absolute URL as it is and prefixes everything else exactly as Omeka does.
 *
 * Registered as a delegator after Omeka's own, so it wraps Omeka's helper and
 * inherits its router and route match.
 */
class Url extends OmekaUrl
{
    /**
     * @param string|null $name
     * @param array<string, mixed> $params
     * @param array<string, mixed>|\Traversable<string, mixed>|bool $options `true`/`false` here means $reuseMatchedParams (three-argument form)
     * @param bool $reuseMatchedParams
     * @return string
     */
    public function __invoke($name = null, $params = [], $options = [], $reuseMatchedParams = false)
    {
        // As in Laminas' and Omeka's helpers: url($name, $params, true)
        // means "reuse matched params", with no options.
        if (3 === func_num_args() && is_bool($options)) {
            $reuseMatchedParams = $options;
            $options = [];
        }
        if ($options instanceof \Traversable) {
            $options = iterator_to_array($options);
        }
        $options = is_array($options) ? $options : [];

        $forceCanonical = !empty($options['force_canonical']);
        unset($options['force_canonical']);

        $url = (string) parent::__invoke($name, $params, $options, $reuseMatchedParams);
        if (!$forceCanonical || self::isAbsolute($url)) {
            return $url;
        }
        $view = $this->getView();
        $serverUrl = $view instanceof PhpRenderer ? $view->plugin('serverUrl') : null;
        return $serverUrl instanceof ServerUrl ? $serverUrl($url) : $url;
    }

    public static function isAbsolute(string $url): bool
    {
        return preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1;
    }
}
