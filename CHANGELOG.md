# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the module uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Public addresses per site: at the root of a host of its own, or on the
  primary host without `/s/`. Configured per site under Modules → DRE Site
  URLs, keyed by site id, and applied only to public sites once switched on.
- Core's `site` route replaced by `Router\SiteRoute`. It matches the new
  addresses and the old ones, and builds canonical links that are absolute
  across hosts. Every child route, core's and other modules', is unchanged.
- Redirects (302 or 301, a setting) from `/s/<slug>/…` to the new address,
  keeping the path and the query string. On a site's own host, the admin,
  logging in and out and the installer redirect to the primary host. GET and
  HEAD only.
- `o-module-dre-site-urls:url` on every site in the REST API.
- The `DRESiteUrls\SiteUrls` service and the `dreSiteUrls()` view helper for
  other modules (docs/INTEGRATION.md).
