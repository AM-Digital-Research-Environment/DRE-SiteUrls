<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Settings\Rules;
use PHPUnit\Framework\TestCase;

/**
 * install() and uninstall() run while the module is inactive, when Omeka
 * autoloads nothing from its src/. v0.1.0 called Settings\Rules there and
 * failed to install with "Class not found", which no in-process test could
 * see: the suite's autoloader serves src/ to every test. This one runs them
 * in a child PHP with Omeka's autoloader only.
 */
final class LifecycleTest extends TestCase
{
    public function testInstallAndUninstallNeedNoSrcClass(): void
    {
        $omeka = getenv('OMEKA_PATH');
        self::assertIsString($omeka, 'OMEKA_PATH is not set');

        $command = [PHP_BINARY, dirname(__DIR__) . '/fixtures/lifecycle-inactive.php'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['OMEKA_PATH' => $omeka] + getenv());
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        self::assertSame(0, $status, $stderr . $stdout);
        $report = json_decode($stdout, true, 8, JSON_THROW_ON_ERROR);
        self::assertSame(Rules::SETTING, $report['setting']);
        self::assertSame([], $report['after_install']);
        self::assertSame(['other' => 1], $report['after_uninstall']);
    }
}
