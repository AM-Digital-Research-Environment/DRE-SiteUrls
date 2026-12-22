<?php

/**
 * Acts on the Omeka S instance of the integration suite, in a process of its
 * own (OmekaInstanceTest runs it):
 *
 *   instance.php <omeka> install              Omeka, then four sites, an item and the module
 *   instance.php <omeka> set <json>           settings by name
 *   instance.php <omeka> rename <id> <slug>   a site's slug
 *   instance.php <omeka> job <server-url>     the links a background job would build
 *
 * Prints one JSON document. INSTANCE_PASSWORD is the password of the user
 * `install` creates.
 */

declare(strict_types=1);

use Omeka\Entity\User;
use Omeka\Mvc\Application;

error_reporting(E_ALL & ~E_DEPRECATED);
[, $root, $command] = $argv;
$arguments = array_slice($argv, 3);
require $root . '/bootstrap.php';
$init = static fn () => Application::init(require OMEKA_PATH . '/application/config/application.config.php')->getServiceManager();
$services = $init();
$result = [];

if ($command === 'install') {
    // Omeka's own installer: it refuses nothing, so this does. Never point
    // the suite at a database that holds anything.
    if ($services->get('Omeka\Connection')->fetchFirstColumn('SHOW TABLES') !== []) {
        fwrite(STDERR, "The database is not empty; the integration suite installs Omeka into an empty one.\n");
        exit(2);
    }
    $installer = $services->get('Omeka\Installer');
    $installer->registerVars('Omeka\Installation\Task\CreateFirstUserTask', [
        'name' => 'Integration',
        'email' => 'admin@example.org',
        'password-confirm' => ['password' => (string) getenv('INSTANCE_PASSWORD')],
    ]);
    $installer->registerVars('Omeka\Installation\Task\AddDefaultSettingsTask', [
        'administrator_email' => 'admin@example.org',
        'installation_title' => 'Integration',
        'time_zone' => 'UTC',
        'locale' => '',
        'server_url' => '',
    ]);
    if (!$installer->install()) {
        fwrite(STDERR, implode("\n", $installer->getErrors()) . "\n");
        exit(1);
    }

    $services = $init();
    $services->get('Omeka\Settings')->set('version_notifications', '0');
    $services->get('Omeka\AuthenticationService')->getStorage()->write(
        $services->get('Omeka\EntityManager')->getRepository(User::class)->findOneBy(['email' => 'admin@example.org'])
    );
    $api = $services->get('Omeka\ApiManager');
    foreach (['amira' => true, 'icdl' => true, 'wm2w' => true, 'draft' => false] as $slug => $public) {
        $site = $api->create('sites', ['o:slug' => $slug, 'o:title' => strtoupper($slug), 'o:theme' => 'default', 'o:is_public' => $public])->getContent();
        $result['sites'][$slug] = $site->id();
    }
    $sites = array_values($result['sites']);
    $result['item'] = $api->create('items', ['o:is_public' => true, 'o:site' => $sites])->getContent()->id();

    $modules = $services->get('Omeka\ModuleManager');
    $module = $modules->getModule('DRESiteUrls');
    if (!$module) {
        fwrite(STDERR, "There is no modules/DRESiteUrls in the Omeka tree.\n");
        exit(1);
    }
    $modules->install($module);
    $result['state'] = $module->getState();
    $result['omeka'] = Omeka\Module::VERSION;
} elseif ($command === 'set') {
    foreach (json_decode($arguments[0], true, 16, JSON_THROW_ON_ERROR) as $id => $value) {
        $services->get('Omeka\Settings')->set($id, $value);
    }
} elseif ($command === 'rename') {
    $services->get('Omeka\Connection')->update('site', ['slug' => $arguments[1]], ['id' => (int) $arguments[0]]);
} elseif ($command === 'job') {
    // The steps of core's perform-job.php before it runs the job.
    $parts = parse_url($arguments[0]);
    $helpers = $services->get('ViewHelperManager');
    $helpers->get('BasePath')->setBasePath('');
    $services->get('Router')->setBaseUrl('');
    $serverUrl = $helpers->get('ServerUrl');
    $serverUrl->setPort($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80));
    $serverUrl->setScheme($parts['scheme']);
    $serverUrl->setHost($parts['host']);

    $contract = $services->get('DRESiteUrls\SiteUrls');
    foreach ($services->get('Omeka\ApiManager')->search('sites')->getContent() as $site) {
        $result['site'][$site->slug()] = $site->siteUrl(null, true);
        $result['contract'][$site->slug()] = $contract->siteUrl($site->slug());
    }
    $item = $services->get('Omeka\ApiManager')->search('items', ['limit' => 1])->getContent()[0];
    $result['item'] = $item->siteUrl('wm2w', true);
} else {
    fwrite(STDERR, "Unknown command: {$command}\n");
    exit(2);
}

echo json_encode($result, JSON_THROW_ON_ERROR);
