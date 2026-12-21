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

Status as checked on 2026-12-21. Line references are to each repository's
`main`/`master` on that day.

### DRE Search

- **Links.** `src/View/SurfaceBootstrap.php:187` builds
  `basePath('/s/' . $siteSlug . '/item')`. Change it to the router:
  `url('site/resource', ['site-slug' => …, 'controller' => 'item'])`. Then
  check the Svelte client for any other path it joins onto `/s/`.
- **The results page and the header bar** are `site/dre-search`, a child of
  `site`, so they follow automatically (`wm2w…/dre-search`). The browser's
  calls go to `/dre-search/api/*`, a top-level route that is the same origin on
  every host. Nothing changes there.
- **A search for every sub-site, without code.** Today a site's corpora are
  declared in `config/module.config.php` (`'sites' => ['icdl']` on four
  profiles). That makes each new sub-site a release. To scale:
  - Let an admin attach existing profiles to a site, under
    **Sites → *{site}* → DRE Search**, instead of `sites` in config.
  - Add one generic profile kind, "the items of this site": its scope is
    `item_site.site_id = <the site>`, the facets of the shared research-item
    mapping, and one collection per site that enables it. A new showcase then
    gets a working search page by ticking a box and reindexing.
  - Keep the cross-site block and union guards keyed on `site_id`.
- **Typesense documents** must keep storing ids, not URLs, so that a change of
  host or prefix never needs a reindex. Check that no mapper stores a page URL.

### DRE SEO

- **robots.txt and sitemaps per host.** On a site's own host, `/robots.txt`
  must list only that host's sitemap, and `/sitemap.xml` must be that site's
  sitemap. Today the module answers for the instance and writes the request
  host into the `Sitemap:` line: under `Host: wm2w…` it already says
  `https://wm2w…/sitemap.xml`. Use `SiteUrls::siteForHost()` to choose the
  site, and `SiteUrls::hosts()` to leave dedicated-host sites out of the
  primary host's sitemap index.
- **IndexNow.** Submit each URL with its own host, and serve the key file on
  every host (IndexNow checks the key on the URL's host).
- **Canonical and `og:url`** come from `serverUrl(true)`. On Omeka S 4.2 that
  is the request's `Host` header, so a request on any name (the IP address,
  a forged header) advertises that name: a gap today, unrelated to sub-sites.
  Omeka S 4.3's *Server URL* setting closes it once filled in, and this module
  re-points `serverUrl()` on a site's own host only, so `serverUrl(true)` is
  right on every known host. Prefer the router or `SiteUrls::siteUrl()` all the
  same; never rebuild the host from the request.
- **Per-site identity** (publisher, noindex, sitemap opt-in) already exists
  (1.5.0). Nothing more is needed there.

### DRE Visualizations

- Six templates build `basePath() . '/s/' . slug`: `featured-collections`,
  `partials/async-surface`, `photo-browse`, `partials/content-neighbours`,
  `sibling-items-sparkline` and `similar-items`. Replace the string with
  `$site->siteUrl()` and pass that as `site-base`. The scripts that join paths
  onto `site-base` need no change.
- The snapshot at `/s/{site}/dre-data/` and the embed controller are children
  of `site`. They follow automatically.
- The canonical-site setting and the `item_site` join stay as they are.

### DRE Linked Data

- IRIs are safe: the base URI is configured, and under `Host: wm2w…` the IRIs
  still name `data.…` (checked).
- `src/Projection/UriScheme.php:76` and `:82` build page links as
  `base . '/s/' . slug . …`. Use `SiteUrls::siteUrl($slug)` when the module is
  present, so that `schema:url` / `foaf:page` name the page's real address and
  not a redirect.

### DRE theme

- `helper/IsHomePage.php` compares the request path with the site's path and
  gives up when either is empty. For a site at the root of a host, both are
  `''`, so the home page is never detected. Treat `''` as `/`.
- `helper/PwaManifest.php` already goes through the router, so `start_url` and
  `scope` follow. Each host gets its own manifest, which is right: a PWA's scope
  is per origin.
- Search the theme for links written as `/s/amira` or the full primary URL.
  Links to AMIRA from a sub-site must be absolute (the router does this) or
  per-site theme settings.

### AMIRA MCP server

- `amira_url` must come from `o-module-dre-site-urls:url` (read `/api/sites/1`
  at start-up and on each snapshot), not from `AMIRA_SITE_BASE` + `/s/amira`.
  Without that change, AMIRA dropping `/s/` makes every citation link a
  redirect.

### omeka-s-docker

- After the first release, add the zip to `deploy/amira/modules.txt`.
- Document the host nginx `server_name` step and the wildcard option in a
  `deploy/amira/` note next to `MCP_HOST_NGINX.md`. Keep `SERVER_NAME` to the
  primary host.
- **Matomo.** nginx injects one `MATOMO_SITE_ID` for every host. For a
  separate count per sub-site, replace it with a `map $host` in
  `_docker/analytics/nginx-analytics-http.conf`.

### MongoDB2OmekaS

Nothing about URLs. Keep assigning `o:site` explicitly and preserving existing
memberships on update. That is what makes a shared-pool sub-site possible.

## Order of work

1. This module, released with the rules off.
2. Links (no behaviour change while the rules are off): DRE Search
   `SurfaceBootstrap`, the six DRE Visualizations templates, DRE Linked Data
   `UriScheme`, the theme's `IsHomePage`.
3. DRE SEO per-host robots, sitemaps and IndexNow.
4. AMIRA MCP server reading `o-module-dre-site-urls:url`.
5. DRE Search per-site corpora from the admin (the scalable part; it does not
   block the first sub-site).
6. Switch on: wm2w first (after DNS, certificate and host nginx), then decide
   whether AMIRA drops `/s/` (`/amira/…`) or takes the root of the primary
   host.
