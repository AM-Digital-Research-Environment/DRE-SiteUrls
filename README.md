# DRE Site URLs

Omeka S module that sets the public address of each site on the Africa Multiple
DRE instance (AMIRA, data.africamultiple.uni-bayreuth.de). A site can be:

| Address | Example | Setting |
|---|---|---|
| at the root of a host of its own | `wm2w.africamultiple.uni-bayreuth.de/item/5` | *Host of its own* |
| at the root of the primary host | `data.africamultiple.uni-bayreuth.de/item/5` | *Host of its own* = the primary host |
| on the primary host without `/s/` | `data.africamultiple.uni-bayreuth.de/amira/item/5` | *Drop /s/* |
| as in core | `data.africamultiple.uni-bayreuth.de/s/icdl/item/5` | nothing |

What the module does once a rule applies:

- **Routes.** Core's `site` route is replaced by one that wraps it and also
  matches the new addresses. Its child routes, core's and every other module's, are
  unchanged, so `/item/5`, `/page/about` and `/dre-search` work on a site's own
  host as they do under `/s/<slug>/`. Top-level routes (`/admin`, `/api`,
  `/files`, `/dre-search/api`, `/robots.txt`, …) keep working on every host.
- **Links.** Everything Omeka builds through its router (navigation,
  `$site->siteUrl()`, `$resource->siteUrl()`, `$this->url()`) gets the new
  address. A link to a site on another host is absolute.
- **Redirects.** `/s/<slug>/…` redirects to the new address, keeping the rest
  of the path and the query string. On a site's own host, `/s/<other>/…`, the
  admin, logging in and out, and the installer redirect to the primary host.
  Only GET and HEAD requests are redirected. The status is 302 or 301, which is
  a setting.
- **API.** Every site in `/api/sites` carries `o-module-dre-site-urls:url`,
  its public base URL.
- **Contract.** The service `DRESiteUrls\SiteUrls` and the view helper
  `dreSiteUrls()` tell other modules which site a host serves, which hosts are
  in use, and a site's base URL ([docs/INTEGRATION.md](docs/INTEGRATION.md)).

**Omeka S 4.3** added a *Server URL* setting (Admin → Settings) that fixes the
scheme and host of every absolute link Omeka writes, so that a forged `Host`
header cannot change them. Upgrading to 4.3 fills it in from the address the
upgrade was run on, so check afterwards that it is the primary host with
`https` (`https://data.africamultiple.uni-bayreuth.de`); this module's settings
page warns when the two hosts differ. The module then:

- takes the scheme and port of its own links and redirects from that setting;
- points `serverUrl()` at a site's own host, on that host only;
- keeps absolute cross-host links from being prefixed twice by Omeka's `url()`
  helper;
- keeps the canonical links to the REST API, which are the records' JSON-LD
  identifiers, on the primary host everywhere.

Rules apply only **once switched on** and only to **public sites**. A private
site keeps `/s/<slug>`, so editors can preview it on the primary host with
their session. Login cookies are host-only: a site's own host is for public
reading, and the admin stays on the primary host.

## Settings

**Modules → DRE Site URLs → Configure** offers the following:

- **Apply the rules.** Off by default. While it is off, every URL is core's.
- **Primary host.** The host of the admin, the API and every site without a host
  of its own. It is required before the rules can be switched on.
- **Redirects.** Temporary (302) while a rule is being tried; permanent (301)
  once it is settled. Browsers keep a 301 even after the rule is removed.
- **One row per site.** Each row takes a host of its own, or *Drop /s/*. A slug
  that is already a top-level path (such as `admin` or `api`) or a page of every
  site (such as `item` or `page`) cannot drop `/s/`. Beside it is the address the
  site has now, and why a saved rule does not apply yet, if it does not.

Rows are stored by site id, so renaming a slug keeps its row. If the new slug
is a reserved path, the site goes back to `/s/<slug>` until it is changed.

The form refuses a save that would close the admin on the host you are using.
If the admin is out of reach all the same (a primary host whose DNS has gone,
say), delete the `dre_site_urls` row of Omeka's `setting` table: every site is
back at `/s/<slug>`.

## Giving a site a host of its own

Do it in this order:

1. Install the module with the rules switched off. Nothing changes.
2. Get the DNS name and a certificate for the host from IT. A wildcard
   (`*.africamultiple.uni-bayreuth.de`) makes this a one-off.
3. On the host's nginx (`/etc/nginx/sites-enabled/data.africamultiple.conf`),
   add the name to `server_name` in the port 80 and 443 blocks. The host nginx
   already passes `Host` through, and the container's nginx answers any name.
   **Do not** add the name to `SERVER_NAME` in the stack's `.env`:
   `compose.amira.yml` builds the MCP server's `AMIRA_SITE_BASE` from it.
4. Make the Omeka site public, fill its row, keep redirects on 302, and switch
   the rules on.
5. Check the site's home page, an item, a page, the search page, an old
   `/s/<slug>/…` address and `/admin` on the new host. Then set redirects to 301.

## Development

The unit tests run against a real Omeka S tree: its Laminas router and its own
`routes.config.php`, with the module's route merged in. A change to core's
`site` route therefore shows up here. CI runs them on 4.2.1 and 4.3.0.

```bash
curl -fsSL https://github.com/omeka/omeka-s/releases/download/v4.3.0/omeka-s-4.3.0.zip -o omeka.zip && unzip -q omeka.zip   # outside the repository
composer install
OMEKA_PATH=/abs/path/omeka-s composer check    # translations, phpcs, PHPStan level 8, PHPUnit
```

The integration suite installs Omeka and the module, starts PHP's web server and
sends it requests. Give it a tree of its own and an **empty** database:

```bash
cp -r /path/to/this/checkout /abs/path/omeka-s/modules/DRESiteUrls    # or a symbolic link
$EDITOR /abs/path/omeka-s/config/database.ini                         # the empty database
OMEKA_PATH=/abs/path/omeka-s OMEKA_INSTANCE=/abs/path/omeka-s composer test:integration
```

The module must not be installed alongside CleanUrl, which replaces the same
route.

## Licence

GPL-3.0-or-later. The route pattern follows IWAC SEO's `SiteRoute` and
Daniel Berthereau's CleanUrl (`SegmentMain`).
