# AMIRA in French: implementation plan

Status: **approved 2026-12-22** with the recommended choices of section 10. The
theme (phase 1) is in progress.
It covers the theme, the five DRE modules, the MongoDB sync and the live server.
Like [INTEGRATION.md](INTEGRATION.md), it says what each repository owes, so
that each can be worked on in a session of its own.

## 1. The approach

The IWAC pattern: **one Omeka site per language**, over the same records.

| | English | French |
| --- | --- | --- |
| Site | `amira` (id 1) | `amira-fr` (created by the maintainer, 2026-12-22) |
| Address | `/amira/…` | `/amira-fr/…` (a DRE Site URLs rule) |
| Site locale | `en_US`, as today | `fr` |
| Page slugs | as today | **the same as English** |
| Records | the same items, same ids | the same items, same ids |

Internationalisation (3.4.26; its dependency Common 3.4.98 is already in the
image) groups the two sites, records which pages are translations of each other
and supplies the switcher. The interface text comes from a `language/fr.mo` in
each repository. A third language later means one more site and one more
catalogue per repository, with no code.

### What is taken from IWAC, and what is not

| IWAC | AMIRA |
| --- | --- |
| Theme template `common/language-switcher.phtml`, `SiteLanguages` helper for 404 pages, disclosure button in `header.js` | Same, restyled with DRE tokens |
| `fr.po` edited by hand, `fr.mo` compiled by a script in the repository and committed | Same |
| IwacVisualizations and IwacSearch keep a second, JavaScript dictionary (`iwac-i18n.js`, `i18n.ts`) | **Not needed.** DRE Search and DRE Visualizations already pass their client strings through Omeka's translator, so one `fr.po` covers PHP and JavaScript |
| Translated page slugs (`accueil`, `a-propos`) and French routes (`/recherche`) | **Same slugs and routes.** The theme's menu copy, SEO's breadcrumb map and the access-page setting all look pages up by slug |
| hreflang from a page table committed to IWAC-SEO, refreshed weekly by a workflow | Read from Internationalisation at run time. AMIRA's rule is per-site settings, not per-site code |

## 2. What the audit found

**Ready.** Every repository but DRE Site URLs has a `template.pot` with a CI
check. The modules all register `language/%s.mo`. Numbers, dates and plurals
follow the page locale. SEO's citation formatter already has French. DRE
Search's default corpora are not tied to a site, so the French site can search
them. Omeka shows an item's page on any site.

**Not ready.** Installing Internationalisation and duplicating the site today
would produce a broken French site:

1. **Visualisations would be blank.** DRE Visualizations serves its data to one
   canonical site id only (`PublishedData`, `DataController`,
   `EmbedController`, `PhotoBrowse`).
2. **The theme would treat it as a foreign sub-site.** Four helpers compare the
   slug with `amira` (`SiteChrome`, `CollectionStats`, `ProjectCollections`,
   `RecordAccess`): no menu copy, unlinked counts, different links.
3. **Theme translations would never load.** `theme.ini` lacks
   `has_translations = true`.
4. **Records would be missing.** The sync creates items with `o:site` set to
   site 1 only. Browse pages, item sets, counts and sitemaps on the French site
   would be empty, or go stale after the first sync, and SEO would withhold the
   canonical link from every record page.
5. **Some chart titles cannot be translated.** DRE Visualizations writes
   per-dashboard titles and descriptions into its snapshots in English
   (`MediaDashboardGenerator`, `EntityDashboardGenerator`), and most never reach
   `template.pot`. Graph categories ("Publication venue", "Contributor") have
   the same problem.
6. **A wrong `fr.mo` takes the French site down.** Omeka merges all catalogues
   of a locale, and Laminas throws when their plural counts differ. Core 4.2.1's
   French declares three forms; the usual French header declares two. IWAC-SEO
   hit this.
7. **Record metadata is English.** The values sampled carry no language tag, so
   subjects, genres, languages, places and record types stay in English until
   phase 3.

### Volume

| Repository | Strings | Words |
| --- | ---: | ---: |
| DRE Visualizations | 752, plus the untracked titles in finding 5 | 5,300 |
| DRE Search | 380 | 1,800 |
| DRE theme | 307 | 1,400 |
| DRE SEO | 120 (mostly admin) | 1,400 |
| DRE Linked Data | 158 | 1,200 |
| DRE Site URLs | about 16 (admin) | small |

That is about 1,600 distinct strings; 90 occur in more than one repository. On
top come 36 site pages, 23 of them with prose.

## 3. Shared rules

Every session follows these.

- **R1. Locale is `fr`**, never `fr_FR`: catalogue files are found by exact name.
- **R2. "Is this AMIRA?" means "is this site in AMIRA's language group?"** Read
  the global setting `internationalisation_site_groups`
  (`[slug => [slug, slug, …]]`). Without it, a site's group is itself, so today's
  behaviour is unchanged. Never test for `amira-fr` by name. ICDL and the other
  sub-sites are in no group and keep their isolation.
- **R3. Catalogues.** Commit `language/fr.po` and `language/fr.mo`. CI fails on
  a stale `.mo`, an untranslated string, a lost placeholder (`%s`, `{n}`) or a
  conflicting plural header. The compiler **omits the `Plural-Forms` header**
  when a catalogue has no plural entries; one that has them must declare core's
  rule, and is tested on Omeka 4.2.1 and 4.3.0.
- **R4. One text domain.** All catalogues share it and the last loaded wins. A
  string core already translates keeps core's French. A string used in several
  repositories has one French, taken from the glossary. The theme's contract
  check compares the catalogues across repositories.
- **R5. French typography.** No-break space (U+00A0) before `:` and inside
  `« »`; narrow no-break space (U+202F) before `;`, `!`, `?` and `%`.
- **R6. English must not change.** With Internationalisation absent, every page
  renders exactly as now. Every release is safe to deploy before the French site
  exists.
- **R7. Identifiers do not change.** `/resource/{id}`, the RDF, the dumps and
  the search index stay as they are in phases 1 and 2.

## 4. Phase 0: foundations

1. **Glossary.** A short table of French terms, approved by you before
   translation starts, stored as `docs/GLOSSARY-FR.md` in DRE-theme: *research
   item*, *Research section*, *Cluster Chronicles*, *featured collections*,
   *AMRC*, *Principal investigator*, *knowledge graph* and the 90 shared strings.
   IWAC's `fr.po` files are the starting point.
2. **Compiler.** Two small ones, each adapted from IWAC: `gettext.js` for the
   npm repositories (theme, Visualizations), `compile-po.php` for the PHP ones
   (Search, SEO, Linked Data, Site URLs). No new dependency.
3. **Local tools.** This Mac has neither PHP nor Docker, so the PHP suites cannot
   run here. Install PHP 8.5 with Homebrew, or rely on each repository's CI
   before merging.

## 5. Phase 1: code, by repository

### DRE theme (first: it sets the group rule and the glossary)

- `has_translations = true` in `config/theme.ini`. The release zip leaves out
  `.po` and `.pot` but keeps `.mo`; the archive check should require `fr.mo`.
- A `SiteGroup` helper for R2; use it in `SiteChrome`, `CollectionStats`,
  `ProjectCollections` and `RecordAccess`.
- Switcher in the header and the mobile drawer: template override, `SiteLanguages`
  for error pages, styles, keyboard behaviour, no-JavaScript fallback. Nothing
  shows on a site without translations.
- Search filters change the address without reloading the page, so the switcher
  copies the current query string when clicked.
- `fr.po` / `fr.mo`; new contract entries for `languageSwitcher`, `languageList`
  and the group setting; the cross-repository catalogue check (R4).
- *Done when* a French fixture page passes the browser suite and axe, and the
  English fixtures are unchanged.

### DRE Visualizations (the largest)

- One `CanonicalSite::serves($site)`: the canonical site or a public site in its
  group. Use it in the four places in finding 1. The snapshot stays single and
  keeps the canonical site's scope.
- Turn precomputed titles, descriptions and categories into keys translated in
  the browser, with the English kept as fallback. Check whether this needs a
  `SCHEMA_VERSION` bump and a regeneration; if so, say so in the changelog.
- Extend the extractor to those strings; `fr.po` / `fr.mo`; ECharts' French month
  names.
- *Done when* every block renders on a second grouped site, stays blank on an
  ungrouped one, and the golden diff has been reviewed.

### DRE Search

- Verify, with tests, the default corpora, header bar, results page and
  Project-records scope on a second site. Little code is expected.
- `fr.po` / `fr.mo`, including config labels and all client strings.
- Long French labels at 320 px in facets, tabs and chips.
- French stopwords are added to the query set only if they do not remove
  meaningful English words.

### DRE SEO

- `hreflang` links for records and paired pages, with `x-default` on English,
  only when the counterpart is public. They are written in the record and page
  listeners, before `view.layout`: Internationalisation adds its own set there
  unless one exists.
- The same alternates in the sitemaps; `og:locale:alternate`.
- `/cite` downloads follow the language of the page they came from.
- Canonicals stay self-referential per language; the JSON-LD `@id` stays the one
  `/resource/{id}`.
- `fr.po` / `fr.mo`. This also settles DRE-SEO issue 11 (the citation formatter's
  English/French tables stay).

### DRE Linked Data

- `fr.po` / `fr.mo` for the page block, its script labels and the admin form.
- Check the block on the French site. No change to RDF.

### DRE Site URLs

- `fr.po` / `fr.mo` for the admin form, with a `template.pot` and its check.
- A test that `languageSwitcher`'s link pattern
  (`url(null, ['site-slug' => …], true)`) is right between two bare sites and
  across two hosts.

### MongoDB2OmekaS (private)

- A profile setting for mirror sites, so that new AMIRA items are created in
  both sites. Updates already preserve memberships. ICDL records stay out.

### omeka-s-docker

- Pin Internationalisation and the new releases in `deploy/amira/modules.txt`
  and `themes.txt`.

## 6. Phase 2: the live server

Try it on a staging copy first. On production, after a database backup:

1. Deploy the phase 1 releases. Nothing visible changes (R6).
2. Install Internationalisation. Set the locale of **every** site explicitly;
   an empty one follows the global locale.
3. `amira-fr` exists already: keep it **private**. In its *Site info* form, copy
   from `amira` the settings, pages, navigation, theme, item pool and item sets,
   with locale `fr`. Internationalisation pairs the pages itself. If the site
   already has a page whose slug `amira` uses, delete or rename it first: the
   copy would otherwise be given another slug.
4. Check the group `amira, amira-fr`, and that the item counts of both sites
   match. ICDL's and Liberia's records must not have been pulled in.
5. Correct what was copied: links in page text that point to `/amira/…`, theme
   settings (banner, footer, contact text), SEO description and publisher.
6. Translate the 36 pages, menu labels and section names. I can draft them; you
   review.
7. Deploy the sync with the mirror site, run it once and compare counts again.
8. Add the `amira-fr` rule in DRE Site URLs, make the site public and include it
   in the sitemaps. Private sites are hidden from visitors' switcher, so nothing
   leaks before this step.
9. Check a record, each page type, search, a chart, an embed, a citation, a 404
   and both switcher directions, on a phone too.

**To undo:** make `amira-fr` private. The English site is untouched.

## 7. Phase 3: French record metadata

A separate project, after launch. Until then the French site has a French
interface around records described in their original language. That is normal
for titles and abstracts, but English facet values will be noticeable.

| Values | Proposed source |
| --- | --- |
| Record types, access rights, audiences, sections | Translated by hand (short lists) |
| Languages, countries | CLDR / ISO names |
| Subjects, genres, places | French labels from the linked Wikidata items, reviewed |
| Titles, abstracts, names | Not translated |

About 3,000 authority terms and 300 places are concerned. The French would be
stored as a second `dcterms:title` tagged `fr`, after the English one. That
touches the public contract, so it needs its own design first:

- Search facets filter by the English text, so French must be a display label
  beside a stable value, or links and saved filters break.
- RDF, search titles and Omeka's cached title take the *first* title value;
  each must be shown to keep the English one.
- The sync must preserve the added values.

## 8. Order and sessions

```text
glossary + compilers ── DRE theme ──┬── DRE Visualizations
                                    ├── DRE Search
                                    ├── DRE SEO
                                    ├── DRE Linked Data + DRE Site URLs
                                    └── MongoDB2OmekaS
                                            └── releases ── staging ── live
```

The theme goes first. The other five touch separate repositories and can run in
parallel, one session and one pull request each, with this file as their brief.
Releases and anything on the server wait for your go-ahead.

## 9. Risks

| Risk | Guard |
| --- | --- |
| French catalogue breaks every French page | R3, tested against real Omeka 4.2.1 and 4.3.0 |
| French site drifts from the English one as records arrive | Sync mirror, and a count comparison in its report |
| Pages edited in one language only | Accepted; pairing makes it visible, and an editor routine is needed |
| Search engines see duplicates | hreflang and self-canonicals; sitemap inclusion only at launch |
| Internationalisation update changes its template or setting | Version pinned; contract entry in the theme |

## 10. Decisions needed

1. **Address:** `amira-fr` with unchanged page slugs (recommended), or
   French slugs, which need a slug map in the theme and SEO.
2. **Launch scope:** launch with a French interface and pages, metadata later
   (recommended), or hold the launch until phase 3.
3. **Admin strings:** translate them too (recommended, as CI can then require a
   complete catalogue), or public strings only.
