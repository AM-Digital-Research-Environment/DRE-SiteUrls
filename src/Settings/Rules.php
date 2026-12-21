<?php
declare(strict_types=1);

namespace DRESiteUrls\Settings;

use DRESiteUrls\Router\UrlMap;

/**
 * The module's one setting, `dre_site_urls`, read, checked and turned into
 * the rules {@see UrlMap} applies.
 *
 * Stored shape (rows are keyed by site id, so renaming a slug keeps them):
 *
 *     [
 *         'enabled' => bool,
 *         'primary_host' => 'data.africamultiple.uni-bayreuth.de',
 *         'redirect_status' => 302 | 301,
 *         'sites' => [4 => ['host' => 'wm2w.africamultiple.uni-bayreuth.de', 'bare' => false], …],
 *     ]
 *
 * Pure functions, so the form's checks and the bootstrap are tested without
 * Omeka.
 */
final class Rules
{
    public const SETTING = 'dre_site_urls';

    /**
     * First path segments that are never a bare slug: Omeka's own document
     * root (files, assets, the installer's directories) and what the AMIRA
     * deployment's nginx answers before Omeka sees the request. The
     * top-level routes are added from the router configuration
     * ({@see reservedSegments()}).
     */
    public const RESERVED = [
        's', 'files', 'application', 'modules', 'themes', 'config', 'data', 'logs', 'vendor',
        'analytics', 'mcp', 'curator', 'sparql', '.well-known', 'index.php',
    ];

    /**
     * @param mixed $stored The setting as Omeka returns it.
     * @return array{enabled: bool, primary_host: string, redirect_status: int, sites: array<int, array{host: string, bare: bool}>}
     */
    public static function normalise($stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $sites = [];
        foreach ((array) ($stored['sites'] ?? []) as $id => $row) {
            if (!is_array($row) || (int) $id <= 0) {
                continue;
            }
            $host = UrlMap::normaliseHost(is_string($row['host'] ?? null) ? $row['host'] : null) ?? '';
            $bare = !empty($row['bare']);
            if ($host === '' && !$bare) {
                continue;
            }
            // A host wins over dropping /s/: the row is kept as bare only
            // when it has no host (and so, here, is bare).
            $sites[(int) $id] = ['host' => $host, 'bare' => $host === ''];
        }
        ksort($sites);
        return [
            'enabled' => !empty($stored['enabled']),
            'primary_host' => UrlMap::normaliseHost(is_string($stored['primary_host'] ?? null) ? $stored['primary_host'] : null) ?? '',
            'redirect_status' => (int) ($stored['redirect_status'] ?? 302) === 301 ? 301 : 302,
            'sites' => $sites,
        ];
    }

    /**
     * The rules in force: enabled, and only for sites that exist and are
     * public. A private site keeps core's `/s/<slug>` so that editors can
     * preview it with their session on the primary host.
     *
     * @param mixed $stored The setting as Omeka returns it.
     * @param array<int, array{slug: string, is_public: bool}> $sites Every site, by id.
     * @return array<string, array{host: ?string, bare: bool}> keyed by slug
     */
    public static function active($stored, array $sites): array
    {
        $settings = self::normalise($stored);
        if (!$settings['enabled'] || $settings['primary_host'] === '') {
            return [];
        }
        $rules = [];
        foreach ($settings['sites'] as $id => $row) {
            if (!isset($sites[$id]) || !$sites[$id]['is_public']) {
                continue;
            }
            $rules[$sites[$id]['slug']] = [
                'host' => $row['host'] !== '' ? $row['host'] : null,
                'bare' => $row['bare'],
            ];
        }
        return $rules;
    }

    /**
     * Check the configuration form's input.
     *
     * @param array<string, mixed> $input The posted form.
     * @param array<int, array{slug: string, is_public: bool}> $sites Every site, by id.
     * @param list<string> $reserved First path segments a bare slug may not take.
     * @return array{0: array{enabled: bool, primary_host: string, redirect_status: int, sites: array<int, array{host: string, bare: bool}>}, 1: list<array{0: string, 1: list<string>}>}
     *         The settings to store, and the errors as untranslated sprintf
     *         formats with their arguments (stored only when there are none).
     */
    public static function fromInput(array $input, array $sites, array $reserved): array
    {
        $errors = [];
        $primaryInput = trim((string) ($input['primary_host'] ?? ''));
        $primary = UrlMap::normaliseHost($primaryInput) ?? '';
        if ($primaryInput !== '' && $primary === '') {
            $errors[] = ['"%s" is not a host name.', [$primaryInput]]; // @translate
        }

        $rows = [];
        $seenHosts = [];
        foreach ((array) ($input['sites'] ?? []) as $id => $row) {
            $id = (int) $id;
            if (!isset($sites[$id]) || !is_array($row)) {
                continue;
            }
            $slug = $sites[$id]['slug'];
            $hostInput = trim((string) ($row['host'] ?? ''));
            $host = UrlMap::normaliseHost($hostInput) ?? '';
            $bare = !empty($row['bare']);
            if ($hostInput !== '' && $host === '') {
                $errors[] = ['Site "%1$s": "%2$s" is not a host name.', [$slug, $hostInput]]; // @translate
                continue;
            }
            if ($host !== '' && $bare) {
                $errors[] = ['Site "%s": choose either its own host or dropping /s/, not both.', [$slug]]; // @translate
                continue;
            }
            if ($host !== '') {
                if (isset($seenHosts[$host])) {
                    $errors[] = ['The host "%1$s" is given to both "%2$s" and "%3$s".', [$host, $seenHosts[$host], $slug]]; // @translate
                    continue;
                }
                $seenHosts[$host] = $slug;
            }
            if ($bare && in_array(strtolower($slug), $reserved, true)) {
                $errors[] = ['Site "%s": its slug is already a top-level path here, so it cannot drop /s/.', [$slug]]; // @translate
                continue;
            }
            if ($host !== '' || $bare) {
                $rows[$id] = ['host' => $host, 'bare' => $bare];
            }
        }

        $enabled = !empty($input['enabled']);
        if ($enabled && $primary === '') {
            $errors[] = ['Give the primary host before switching the rules on.', []]; // @translate
        }

        $settings = self::normalise([
            'enabled' => $enabled,
            'primary_host' => $primary,
            'redirect_status' => (int) ($input['redirect_status'] ?? 302),
            'sites' => $rows,
        ]);
        return [$settings, $errors];
    }

    /**
     * The first literal segment of every top-level route but core's `top`
     * and `site`, plus {@see self::RESERVED}: what a bare slug would collide
     * with. A Regex route is read from its `spec`, else from the literal its
     * regex starts with (core's `/login(/.*)?`); a route whose first segment
     * is a parameter adds nothing.
     *
     * @param array<string, mixed> $routes The merged `router.routes` configuration.
     * @return list<string>
     */
    public static function reservedSegments(array $routes): array
    {
        $segments = self::RESERVED;
        foreach ($routes as $name => $route) {
            if ($name === 'top' || $name === 'site' || !is_array($route)) {
                continue;
            }
            $options = is_array($route['options'] ?? null) ? $route['options'] : [];
            foreach (['route', 'spec', 'regex'] as $key) {
                $pattern = $options[$key] ?? null;
                if (is_string($pattern) && preg_match('#^\^?/([A-Za-z0-9._-]+)#', $pattern, $parts) === 1) {
                    $segments[] = strtolower($parts[1]);
                    break;
                }
            }
        }
        $segments = array_values(array_unique($segments));
        sort($segments);
        return $segments;
    }
}
