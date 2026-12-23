# Sub-sites across the DRE modules

The goal is for a new sub-site (World-making on Two Wheels, Liberia, the next
project showcase) to need **no code change and no release** in any repository:
an Omeka site, a few admin settings, and optionally a hostname. This document
lists what each repository must do for that, and the contract this module
offers them.

## The contract

1. **Build site URLs through Omeka's router, never by hand.**
   `$site->siteUrl()`, `$site->siteUrl(null, true)`, `$resource->siteUrl($slug)`,
   `$this->url('site/resource-id', […])`. This module's route makes every one of
   them right: relative on the site's own host, absolute across hosts. Never
   build `'/s/' . $slug` or `basePath() . '/s/' . …`. Each such string is a
   redirect at best, and a wrong host at worst.
2. **Ask `DRESiteUrls\SiteUrls` what the router cannot answer.** For example:
   which site this host serves (robots.txt, sitemaps, IndexNow), the hosts in
   use, or a site's base URL for a script that joins paths itself. The module
   is optional, so guard the call:

   ```php
   $siteUrls = $services->has('DRESiteUrls\SiteUrls') ? $services->get('DRESiteUrls\SiteUrls') : null;
   $host = $siteUrls?->homeHost($slug);           // null: no rules, behave as core
   $slug = $siteUrls?->siteForHost($request->getUri()->getHost());
   ```

   In a template, guard with `$this->getHelperPluginManager()->has('dreSiteUrls')`.
3. **Clients outside Omeka read the URL from the API.** Every site in
   `/api/sites` carries `o-module-dre-site-urls:url`, the base of its pages.
   Never derive it from a slug and a base URL.
4. **Scope by `site_id`, never by slug or host.** Isolation between AMIRA and
   its sub-sites stays what the ICDL work built (`item_site`, `site_id` on API
   queries). Hosts and prefixes are presentation only and can change. A site id
   cannot.
5. **Per-site settings, not per-site code.** Anything that differs between
   sub-sites (which search corpora a site shows, its publisher name, its Matomo
   id) is a site setting or an admin choice. A new site must never need a new
   entry in a repository's config file.

## Repository by repository

Status as checked on 2026-12-22, on each repository's `main`/`master`. Every
change this plan asked for before the first sub-site is on `main`.

| Repository | State |
|---|---|
| DRE Search | Done: links through the router; corpora per site from the admin (1.50.0) |
| DRE SEO | Done: robots.txt, sitemaps and IndexNow per host (`src/Service/SiteHosts.php`) |
| DRE Visualizations | Done: `site-base` comes from the router in every template |
| DRE Linked Data | Done: `UriScheme` asks `SiteUrls`, with `/s/<slug>` as fallback |
| DRE theme | Done: `IsHomePage` at the root of a host |
| AMIRA MCP server | Done: reads `o-module-dre-site-urls:url` |
| omeka-s-docker | v0.2.0 in `deploy/amira/modules.txt`; Matomo per host is open |
| MongoDB2OmekaS | Nothing to do |

### What each one must keep doing

- **DRE Search.** Typesense documents store ids, not URLs, so that a change of
  host or prefix never needs a reindex. Cross-site blocks and union guards are
  keyed on `site_id`.
- **DRE SEO.** Prefer the router or `SiteUrls::siteUrl()` to `serverUrl(true)`,
  and never rebuild the host from the request. On Omeka S 4.2, `serverUrl()` is
  the request's `Host` header, so a request on any name advertises that name;
  4.3's *Server URL* setting closes that once filled in, and this module
  re-points it on a site's own host only.
- **DRE Visualizations.** The snapshot at `/s/{site}/dre-data/` and the embed
  controller are children of `site` and follow by themselves. The
  canonical-site setting and the `item_site` join stay as they are.
- **DRE Linked Data.** IRIs come from the configured base URI, never from the
  host.
- **DRE theme.** Links to AMIRA from a sub-site are absolute, which the router
  does. Each host gets its own web app manifest: a PWA's scope is per origin.
- **AMIRA MCP server.** `amira_url` never comes from a slug joined to a base.
- **MongoDB2OmekaS.** Assign `o:site` explicitly and preserve existing
  memberships on update. That is what makes a shared-pool sub-site possible.

Record identifiers do not depend on this module's rules: the JSON-LD `@id` of a
record names the primary host on every host.

## Still to do

1. **Matomo** (omeka-s-docker). nginx injects one `MATOMO_SITE_ID` for every
   host. For a separate count per sub-site, replace it with a `map $host` in
   `_docker/analytics/nginx-analytics-http.conf`.
2. **Switch on.** wm2w first (after DNS, certificate and host nginx; README.md
   has the steps). AMIRA has dropped `/s/` (`/amira/…`, December 2026); whether
   it takes the root of the primary host is still open. Keep `SERVER_NAME` to
   the primary host.
