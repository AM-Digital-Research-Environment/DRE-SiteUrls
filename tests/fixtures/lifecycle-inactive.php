<?php

/**
 * Runs Module::install() and uninstall() as Omeka does for a module that is
 * not active yet: Omeka's own classes load, Module.php is required, and no
 * DRESiteUrls\ class can be autoloaded. Run by LifecycleTest in a child
 * process, so the test suite's own autoloader is not there to hide a use.
 *
 * Prints the settings after each step as JSON; exits 3 when a src/ class
 * was asked for.
 */

declare(strict_types=1);

use Laminas\ServiceManager\ServiceManager;

$omeka = (string) getenv('OMEKA_PATH');
require $omeka . '/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'DRESiteUrls\\')) {
        fwrite(STDERR, 'src/ class used while the module is inactive: ' . $class . "\n");
        exit(3);
    }
}, true, true);

require dirname(__DIR__, 2) . '/Module.php';

$settings = new class {
    /** @var array<string, mixed> */
    public array $values = ['dre_site_urls' => ['enabled' => true]];

    public function get(string $id, mixed $default = null): mixed
    {
        return $this->values[$id] ?? $default;
    }

    public function set(string $id, mixed $value): void
    {
        $this->values[$id] = $value;
    }

    public function delete(string $id): void
    {
        unset($this->values[$id]);
    }
};
$services = new ServiceManager(['services' => ['Omeka\Settings' => $settings]]);
$module = new DRESiteUrls\Module();

$report = [];
$settings->values = [];
$module->install($services);
$report['after_install'] = $settings->values;
$settings->values = ['dre_site_urls' => ['enabled' => true], 'other' => 1];
$module->uninstall($services);
$report['after_uninstall'] = $settings->values;
// Read last, so that only install() and uninstall() decide whether this runs.
$report['setting'] = defined('DRESiteUrls\\Module::SETTING') ? constant('DRESiteUrls\\Module::SETTING') : null;

echo json_encode($report, JSON_THROW_ON_ERROR);
