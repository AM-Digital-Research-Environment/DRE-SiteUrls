# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the module uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed

- An address with a slash at its end (`/amira/`, `/amira/item/`) redirects to
  the page without it. Omeka's routes know no closing slash, so it was a bare
  "not found". Only a site's own pages are redirected: the admin, the API and
  unknown addresses keep Omeka's answer.

## [0.3.0] - 2026-12-22

### Added

- The settings page shows and links the address each site has now, and says why
  a saved rule does not apply (the rules are off, the site is private, the slug
  is reserved).
- It warns when Omeka S 4.3's *Server URL* setting is empty or names another
  host than the primary one, and when the primary host is not the one in use.

### Changed

- A failure to read the rules is written to Omeka's log. The module still falls
  back to core's addresses.
- Host fields are wide enough for a full host name, a private site is marked in
  words, and the table's headers are tied to their columns for screen readers.

### Fixed

- Links built in a background job were `http://` for every site with a rule,
  even on an instance served over https. They now have the scheme and port
  Omeka gives the job, and https when nothing does.
- On Omeka S 4.3, redirects and cross-host links follow the *Server URL*
  setting's scheme and port, as core's own links do.
- `SiteUrls::siteUrl()` left out the scheme and host while the rules were
  switched off, where its contract promises an absolute URL.
- On a site's own host, an admin address such as `/admin/item?page=3` redirects
  to that page on the primary host, as documented. Omeka's login redirect used
  to run first and send every visitor who was not logged in to a bare `/login`.
- `/s/<slug>` of a private site, requested on another site's host, redirects to
  the primary host instead of answering 404.
- On Omeka S 4.3, a record's API identifier (its JSON-LD `@id`, also in public
  pages) no longer changes with the host the record is read on: canonical API
  links always name the primary host.
- A site whose slug has become a top-level path since its rule was saved
  (renamed to `api`, say) keeps `/s/<slug>`. Its old address redirected to the
  REST API.
- `item`, `media`, `item-set`, `page` and the pages other modules add to a site
  are reserved too: a site with such a slug and without `/s/` hid those pages
  of a site at the root of the primary host.
- The form refuses a save that would close the admin to whoever sends it: the
  host in use is given to a site and the primary host, mistyped, is another
  name. Undoing it took the database.
- A refused save kept none of what was typed. The form now comes back as it was
  sent, with each error beside its field.

## [0.2.0] - 2026-12-22

### Added

- French for the configuration form and its messages (`language/fr.po`,
  compiled to `fr.mo`), with a `template.pot` and `composer i18n:check`, which
  CI runs.
- Tests that a language switcher's links, the current route with another
  `site-slug`, reach the other site's real address: between two sites without
  `/s/`, to a host of its own and back, and to a site that keeps `/s/`.

## [0.1.1] - 2026-12-21

### Fixed

- Installing failed with `Class "DRESiteUrls\Settings\Rules" not found`.
  Omeka runs `install()` before the module is active, when it does not yet
  autoload the module's `src/`. Install and uninstall now use no class from
  `src/`, and a test runs them the way Omeka does. Installing writes no
  setting: without one, the rules are off.

## [0.1.0] - 2026-12-21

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
- A delegator around Omeka's `url()` helper. Omeka builds a `force_canonical`
  URL by putting `serverUrl()` in front of the router's result, which would
  have doubled a link to a site on another host
  (`https://data…https://wm2w…/item/5`). An absolute URL is now kept as it is.
- On a site's own host, `serverUrl()` names that host. Omeka S 4.3's Server
  URL setting otherwise fixes it to the primary host, which would make
  canonical and Open Graph URLs of the site's pages wrong. Only hosts entered
  in the module's settings are trusted, so the setting still protects against
  forged `Host` headers.
- A release workflow: the tag runs the whole CI, checks the versions and
  publishes `DRESiteUrls.zip` with its checksum.
- Tested against Omeka S 4.2.1 and 4.3.0. The route wraps a Laminas Segment
  rather than extending it: laminas-router 3.19, shipped with Omeka S 4.3,
  marks Segment `@final`.
