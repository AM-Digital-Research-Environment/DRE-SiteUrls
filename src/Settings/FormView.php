<?php
declare(strict_types=1);

namespace DRESiteUrls\Settings;

use DRESiteUrls\Router\UrlMap;

/**
 * What the configuration form shows: the values in its fields, the state of
 * each site's saved rule, and what an administrator should look at.
 *
 * Pure functions, as in {@see Rules}; the template only prints.
 */
final class FormView
{
    /** The site has no saved rule. */
    public const STATE_NONE = 'none';
    /** Its saved rule applies. */
    public const STATE_APPLIED = 'applied';
    /** Its saved rule waits for the rules to be switched on. */
    public const STATE_OFF = 'off';
    /** Its saved rule waits for the site to be public. */
    public const STATE_PRIVATE = 'private';
    /** Its saved rule cannot apply: the slug has become a top-level path. */
    public const STATE_RESERVED = 'reserved';

    /**
     * The values of the fields: the saved settings, or the form as it was
     * sent when it was refused, so that one wrong host does not cost every
     * other edit.
     *
     * @param mixed $stored The setting as Omeka returns it.
     * @param array<string, mixed>|null $refused The posted form that was not saved.
     * @return array{enabled: bool, primary_host: string, redirect_status: int, sites: array<int, array{host: string, bare: bool}>}
     */
    public static function values($stored, ?array $refused): array
    {
        if ($refused === null) {
            return Rules::normalise($stored);
        }
        $sites = [];
        foreach ((array) ($refused['sites'] ?? []) as $id => $row) {
            if (is_array($row)) {
                $sites[(int) $id] = ['host' => self::text($row['host'] ?? null), 'bare' => !empty($row['bare'])];
            }
        }
        return [
            'enabled' => !empty($refused['enabled']),
            'primary_host' => self::text($refused['primary_host'] ?? null),
            'redirect_status' => self::text($refused['redirect_status'] ?? null) === '301' ? 301 : 302,
            'sites' => $sites,
        ];
    }

    /**
     * What became of a site's saved rule.
     *
     * @param mixed $stored The setting as Omeka returns it.
     * @param list<string> $reserved First path segments a bare slug may not take.
     */
    public static function state($stored, int $id, string $slug, bool $isPublic, array $reserved): string
    {
        $settings = Rules::normalise($stored);
        if (!isset($settings['sites'][$id])) {
            return self::STATE_NONE;
        }
        if ($settings['sites'][$id]['bare'] && Rules::isReserved($slug, $reserved)) {
            return self::STATE_RESERVED;
        }
        if (!$isPublic) {
            return self::STATE_PRIVATE;
        }
        return $settings['enabled'] && $settings['primary_host'] !== '' ? self::STATE_APPLIED : self::STATE_OFF;
    }

    /**
     * What does not fit together between the saved settings, Omeka's Server
     * URL setting and the host in use.
     *
     * @param mixed $stored The setting as Omeka returns it.
     * @param ?string $serverUrl Omeka's `server_url` setting ('' when empty); null before Omeka S 4.3, which added it.
     * @return list<array{0: string, 1: list<string>}> Untranslated sprintf formats with their arguments.
     */
    public static function warnings($stored, ?string $serverUrl, string $currentHost): array
    {
        $settings = Rules::normalise($stored);
        $primary = $settings['primary_host'];
        if ($primary === '') {
            return [];
        }
        $warnings = [];
        $serverHost = UrlMap::normaliseHost($serverUrl);
        if ($serverUrl !== null && $serverHost === null) {
            $warnings[] = ['Omeka\'s Server URL setting is empty. Enter the address of the primary host there (Settings), so that a forged Host header cannot change the links Omeka writes.', []]; // @translate
        } elseif ($serverHost !== null && $serverHost !== $primary) {
            $warnings[] = ['Omeka\'s Server URL setting names "%1$s", but the primary host is "%2$s". They should be the same.', [$serverHost, $primary]]; // @translate
        }
        $current = UrlMap::normaliseHost($currentHost);
        if ($settings['enabled'] && $current !== null && $current !== $primary) {
            $warnings[] = ['You are using "%1$s", but the primary host is "%2$s". Check that it is spelt correctly.', [$current, $primary]]; // @translate
        }
        return $warnings;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
