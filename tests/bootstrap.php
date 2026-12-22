<?php
declare(strict_types=1);

/*
 * The tests run against a real Omeka S tree (OMEKA_PATH; 4.2.1 or 4.3.0): its Laminas
 * router and its own route configuration, so a change in core's `site` route
 * shows up here. Omeka's autoloader is registered first, as it is at run
 * time, then the module's (its classes and the development tools).
 */
$omeka = getenv('OMEKA_PATH');
if (!is_string($omeka) || $omeka === '' || !is_file($omeka . '/vendor/autoload.php')) {
    fwrite(STDERR, "Set OMEKA_PATH to an unpacked Omeka S release (see README.md).\n");
    exit(1);
}
define('DRE_SITE_URLS_OMEKA_PATH', rtrim($omeka, '/\\'));
require DRE_SITE_URLS_OMEKA_PATH . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/autoload.php';
