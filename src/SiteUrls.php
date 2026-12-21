<?php
declare(strict_types=1);

namespace DRESiteUrls;

use DRESiteUrls\Router\UrlMap;

/**
 * The module's public contract: where a site's pages live.
 *
 * Other modules and the theme get it as the service `DRESiteUrls\SiteUrls`
 * or the view helper `dreSiteUrls()`, guarded, since the module is optional:
 *
 *     $services->has('DRESiteUrls\SiteUrls') ? $services->get('DRESiteUrls\SiteUrls') : null
 *     $this->getHelperPluginManager()->has('dreSiteUrls') ? $this->dreSiteUrls() : null
 *
 * Most code needs none of this. Anything that builds a site URL through
 * Omeka's router (`$site->siteUrl()`, `$resource->siteUrl()`,
 * `$this->url('site/…')`, navigation) already gets the right one, absolute
 * when the site lives on another host. Use this for what the router cannot
 * answer: which site a host serves (robots.txt, sitemaps, IndexNow per
 * host), the hosts in use, or a site's base URL for a script that joins
 * paths itself. Never build `'/s/' . $slug` by hand.
 *
 * Every method answers as core does when the module is switched off.
 */
final class SiteUrls
{
    /** Whether any site has an address other than core's `/s/<slug>`. */
    public function isActive(): bool
    {
        return UrlMap::isActive();
    }

    /**
     * A site's base URL, without a trailing slash (except `…/` for a site at
     * the root of its host): absolute on its home host by default, or
     * root-relative where the current host is its home.
     */
    public function siteUrl(string $slug, bool $absolute = true): string
    {
        return UrlMap::siteBase($slug, $absolute);
    }

    /** The path a site's URLs start with: '', '/<slug>' or '/s/<slug>'. */
    public function prefix(string $slug): string
    {
        return UrlMap::prefixFor($slug);
    }

    /** The host a site's pages belong on: its own, else the primary host. */
    public function homeHost(string $slug): ?string
    {
        return UrlMap::homeHostFor($slug);
    }

    /** The site served at the root of a host, if any. */
    public function siteForHost(?string $host): ?string
    {
        return UrlMap::siteForHost($host);
    }

    /** The site served at the root of the host of this request, if any. */
    public function currentHostSite(): ?string
    {
        return UrlMap::currentHostSite();
    }

    /** Whether this request came in on a site's own host other than the primary one. */
    public function onDedicatedHost(): bool
    {
        return UrlMap::onDedicatedHost();
    }

    /** The host of the admin, the API, and every site without a host of its own. */
    public function primaryHost(): ?string
    {
        return UrlMap::primaryHost();
    }

    /** @return array<string, string> Sites with a host of their own: slug => host. */
    public function hosts(): array
    {
        return UrlMap::hosts();
    }

    /** @return list<string> Sites served at `/<slug>` on the primary host. */
    public function bareSlugs(): array
    {
        return UrlMap::bareSlugs();
    }
}
