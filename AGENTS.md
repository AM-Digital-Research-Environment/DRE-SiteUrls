# AGENTS.md

Instructions for coding agents (Codex reads this file; Claude Code reads it
through `CLAUDE.md`).

## What this is

DRE Site URLs, the Omeka S 4.2.1 module (PHP 8.4 floor, production 8.5) that
sets each site's public address on the AMIRA instance: a host of its own, the
primary host without `/s/`, or core's `/s/<slug>`. README.md says what it does;
docs/INTEGRATION.md is the contract with the other DRE modules and the work
each of them owes.

## Commands

```bash
composer install
OMEKA_PATH=/abs/path/omeka-s composer check   # translations + phpcs + PHPStan level 8 + PHPUnit
composer i18n                                 # after adding, changing or removing a translatable string; then translate it in language/fr.po
```

The tests need an unpacked Omeka S release in `OMEKA_PATH` (CI runs 4.2.1 and
4.3.0: `https://github.com/omeka/omeka-s/releases/download/v4.3.0/omeka-s-4.3.0.zip`).
They build a real Laminas router from core's `routes.config.php`, and Omeka's
own `url()` helper.

## How it works, and what bites

- **`config/module.config.php` overrides only `site`'s `type`.** Omeka merges
  module config into core's, so options, defaults, child routes and the
  route's place in the stack stay core's. That place matters: Laminas tries
  routes of equal priority last-registered first, so every top-level route
  wins over a site at the root of a host. Never give the route a priority.
- **Routes cannot reach services.** `Router\UrlMap` is static and is filled
  once per request by `Settings\Bootstrap` (from `onBootstrap`). Anything new
  the route needs goes through it. Call `UrlMap::reset()` in tests.
- **Match liberally, assemble canonically.** `/s/<slug>` always matches. When
  that is not the canonical address, the match carries
  `SiteRoute::REDIRECT_FROM` (the prefix length) and `Mvc\RedirectListener`
  cuts the prefix out of the path as it arrived. It does not re-assemble,
  because other modules' children need not survive a round trip.
- **Cross-host links** come from setting the host on `$options['uri']` in
  `assemble()`. TreeRouteStack then returns an absolute URL, as it does for
  its own Hostname route.
- **Only public sites get rules** (`Rules::active()`). This is what lets
  editors preview a private site with their session: login cookies are
  host-only.
- **Unknown hosts are never redirected** for their host (the stack's internal
  `web`, a bare IP). Only prefixes are corrected there.
- **The API is not redirected** on a site's host: scripts in its pages may
  call it relative to the page.
- **Omeka's `url()` helper, not the router, does `force_canonical`.** It strips
  the option and prefixes `serverUrl()` to the router's result.
  `View\Helper\Url`, a delegator after core's, keeps a URL the route already
  made absolute. Test links through the helper (`UrlHelperTest`) as well as
  the router.
- **Omeka S 4.3's Server URL setting fixes `serverUrl()`'s host.**
  `Bootstrap::pointServerUrl()` sets it to the request's host only on a host
  the rules give to a site, never on another name.
- **install(), upgrade() and uninstall() run while the module is inactive**,
  when Omeka does not autoload `src/`: no `DRESiteUrls\` class may be used
  there. v0.1.0 used `Settings\Rules` and could not be installed.
  `LifecycleTest` runs them in a child PHP with Omeka's autoloader only.
- **Not with CleanUrl.** Both replace `site`.

## Releasing

Fill `## [Unreleased]` in CHANGELOG.md as you work. Then, on a clean, green
`main`:

```bash
composer bump-version -- X.Y.Z   # module.ini + the dated CHANGELOG heading; never edit the version by hand
git commit -am "Release vX.Y.Z" && git tag vX.Y.Z && git push origin main vX.Y.Z
```

The tag runs `.github/workflows/release.yml`: the whole CI on the tagged
tree, `--check` of the versions, the zip and its contents, then the GitHub
release with that version's CHANGELOG section as its notes. Never build the
zip by hand. Deploying is a separate step: the release zip's URL goes into
omeka-s-docker's `deploy/amira/modules.txt`.

## Conventions

- British English in user-visible copy and documentation.
- Strict types, PSR-12. Comments explain why.
- Every behaviour change comes with a test and a line under `## [Unreleased]`
  in CHANGELOG.md.
- Never declare `laminas/*` or `psr/*` in composer.json: Omeka's vendor
  provides them.
