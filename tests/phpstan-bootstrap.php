<?php
declare(strict_types=1);

// PHPStan reads Omeka's classes from the tree in OMEKA_PATH, as the module
// does at run time (Omeka's own src/ is mapped by its composer autoloader).
$omeka = getenv('OMEKA_PATH');
if (!is_string($omeka) || !is_file($omeka . '/vendor/autoload.php')) {
    throw new RuntimeException('Set OMEKA_PATH to an unpacked Omeka S 4.2.1 release.');
}
require $omeka . '/vendor/autoload.php';
