<?php

/**
 * Writes or checks the module's version in every place that states it.
 *
 *   php .github/scripts/bump-version.php 0.2.0          # write
 *   php .github/scripts/bump-version.php --check 0.2.0  # what release.yml runs
 *
 * Writing sets `version` in config/module.ini and turns the CHANGELOG's
 * `## [Unreleased]` section into `## [X.Y.Z] - YYYY-MM-DD` under a fresh, empty
 * `## [Unreleased]`. It refuses an empty Unreleased section: the release notes
 * are that section. Checking fails unless both files name the version, so a
 * tag can never ship a zip whose module.ini says something else.
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$args = array_slice($argv, 1);
$check = $args !== [] && $args[0] === '--check';
if ($check) {
    array_shift($args);
}
$version = $args[0] ?? '';
if (preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/D', $version) !== 1) {
    fwrite(STDERR, "Usage: bump-version.php [--check] X.Y.Z\n");
    exit(2);
}

$iniPath = $root . '/config/module.ini';
$changelogPath = $root . '/CHANGELOG.md';
$ini = (string) file_get_contents($iniPath);
$changelog = (string) file_get_contents($changelogPath);
$versionLine = '/^(version\s*=\s*)"[^"]*"/m';
$heading = '## [' . $version . '] - ';

if ($check) {
    $errors = [];
    if (preg_match($versionLine, $ini, $m) !== 1 || !str_contains($m[0], '"' . $version . '"')) {
        $errors[] = 'config/module.ini does not declare version "' . $version . '"';
    }
    if (preg_match('/^' . preg_quote($heading, '/') . '\d{4}-\d{2}-\d{2}$/m', $changelog) !== 1) {
        $errors[] = 'CHANGELOG.md has no dated "' . $heading . 'YYYY-MM-DD" section';
    }
    foreach ($errors as $error) {
        fwrite(STDERR, $error . "\n");
    }
    exit($errors === [] ? 0 : 1);
}

if (!preg_match('/^## \[Unreleased\]\n(.*?)(?=^## |\z)/ms', $changelog, $m) || trim($m[1]) === '') {
    fwrite(STDERR, "CHANGELOG.md has no notes under ## [Unreleased]\n");
    exit(1);
}
if (str_contains($changelog, '## [' . $version . ']')) {
    fwrite(STDERR, 'CHANGELOG.md already has a section for ' . $version . "\n");
    exit(1);
}

$ini = (string) preg_replace($versionLine, '${1}"' . $version . '"', $ini, 1);
$changelog = (string) preg_replace(
    '/^## \[Unreleased\]$/m',
    "## [Unreleased]\n\n" . $heading . gmdate('Y-m-d'),
    $changelog,
    1
);
file_put_contents($iniPath, $ini);
file_put_contents($changelogPath, $changelog);
echo 'Version ' . $version . " written to config/module.ini and CHANGELOG.md\n";
