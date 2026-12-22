<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Router\UrlMap;
use DRESiteUrls\Settings\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    /** @var array<int, array{slug: string, is_public: bool}> */
    private const SITES = [
        1 => ['slug' => 'amira', 'is_public' => true],
        3 => ['slug' => 'icdl', 'is_public' => false],
        4 => ['slug' => 'world-making-on-two-wheels', 'is_public' => true],
        5 => ['slug' => 'admin', 'is_public' => true],
    ];

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function hosts(): iterable
    {
        yield 'plain' => ['wm2w.example.org', 'wm2w.example.org'];
        yield 'case and spaces' => ['  WM2W.Example.ORG ', 'wm2w.example.org'];
        yield 'scheme, port and path' => ['https://wm2w.example.org:8443/s/x', 'wm2w.example.org'];
        yield 'trailing dot' => ['wm2w.example.org.', 'wm2w.example.org'];
        yield 'localhost name' => ['wm2w.localhost', 'wm2w.localhost'];
        yield 'empty' => ['', null];
        yield 'underscore' => ['bad_host.example.org', null];
        yield 'space inside' => ['wm2w example.org', null];
        yield 'null' => [null, null];
    }

    #[DataProvider('hosts')]
    public function testHostsAreNormalised(?string $input, ?string $expected): void
    {
        self::assertSame($expected, UrlMap::normaliseHost($input));
    }

    public function testOnlyPublicSitesGetRules(): void
    {
        $stored = [
            'enabled' => true,
            'primary_host' => 'data.example.org',
            'sites' => [
                1 => ['host' => '', 'bare' => true],
                3 => ['host' => 'icdl.example.org', 'bare' => false],
                4 => ['host' => 'wm2w.example.org', 'bare' => false],
                9 => ['host' => 'gone.example.org', 'bare' => false],
            ],
        ];
        self::assertSame([
            'amira' => ['host' => null, 'bare' => true],
            'world-making-on-two-wheels' => ['host' => 'wm2w.example.org', 'bare' => false],
        ], Rules::active($stored, self::SITES));
    }

    public function testNothingAppliesWhenSwitchedOffOrWithoutPrimaryHost(): void
    {
        $sites = [4 => ['host' => 'wm2w.example.org', 'bare' => false]];
        self::assertSame([], Rules::active(['enabled' => false, 'primary_host' => 'data.example.org', 'sites' => $sites], self::SITES));
        self::assertSame([], Rules::active(['enabled' => true, 'primary_host' => '', 'sites' => $sites], self::SITES));
        self::assertSame([], Rules::active(null, self::SITES));
    }

    public function testValidInputIsStored(): void
    {
        [$settings, $errors] = Rules::fromInput([
            'enabled' => '1',
            'primary_host' => 'Data.Example.org',
            'redirect_status' => '301',
            'sites' => [
                1 => ['host' => '', 'bare' => '1'],
                3 => ['host' => '', 'bare' => '0'],
                4 => ['host' => 'https://wm2w.example.org/', 'bare' => '0'],
            ],
        ], self::SITES, ['admin', 'api', 's']);
        self::assertSame([], $errors);
        self::assertSame([
            'enabled' => true,
            'primary_host' => 'data.example.org',
            'redirect_status' => 301,
            'sites' => [
                1 => ['host' => '', 'bare' => true],
                4 => ['host' => 'wm2w.example.org', 'bare' => false],
            ],
        ], $settings);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'bad primary host' => [['primary_host' => 'not a host'], 'is not a host name'];
        yield 'on without primary host' => [['enabled' => '1', 'primary_host' => ''], 'primary host'];
        yield 'bad site host' => [['sites' => [4 => ['host' => 'x_y.example.org']]], 'is not a host name'];
        yield 'host and bare' => [['sites' => [4 => ['host' => 'wm2w.example.org', 'bare' => '1']]], 'not both'];
        yield 'duplicate host' => [['sites' => [1 => ['host' => 'x.example.org'], 4 => ['host' => 'X.example.org']]], 'given to both'];
        yield 'reserved bare slug' => [['sites' => [5 => ['bare' => '1']]], 'top-level path'];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputIsRefused(array $input, string $message): void
    {
        [, $errors] = Rules::fromInput($input, self::SITES, ['admin', 'api', 's']);
        self::assertNotSame([], $errors);
        $texts = array_map(static fn (array $error): string => vsprintf($error[0], $error[1]), $errors);
        self::assertStringContainsString($message, implode("\n", $texts));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, ?string, bool}>
     */
    public static function lockouts(): iterable
    {
        $rows = [1 => ['host' => 'data.example.org'], 4 => ['host' => 'wm2w.example.org']];
        yield 'mistyped primary host' => [['enabled' => '1', 'primary_host' => 'daat.example.org', 'sites' => $rows], 'data.example.org', true];
        yield 'the root of the primary host' => [['enabled' => '1', 'primary_host' => 'data.example.org', 'sites' => $rows], 'data.example.org', false];
        yield 'rules off' => [['enabled' => '0', 'primary_host' => 'daat.example.org', 'sites' => $rows], 'data.example.org', false];
        yield 'a host the rules do not name' => [['enabled' => '1', 'primary_host' => 'data.example.org', 'sites' => $rows], '10.0.0.5', false];
        yield 'host unknown' => [['enabled' => '1', 'primary_host' => 'daat.example.org', 'sites' => $rows], null, false];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('lockouts')]
    public function testASaveThatWouldCloseTheAdminIsRefused(array $input, ?string $currentHost, bool $refused): void
    {
        [, $errors] = Rules::fromInput($input, self::SITES, [], $currentHost);
        self::assertSame($refused ? [Rules::FIELD_PRIMARY_HOST] : [], array_column($errors, 2));
    }

    public function testErrorsNameTheFieldTheyAreAbout(): void
    {
        [, $errors] = Rules::fromInput([
            'primary_host' => 'not a host',
            'sites' => [1 => ['host' => 'x_y'], 4 => ['host' => 'wm2w.example.org', 'bare' => '1'], 5 => ['bare' => '1']],
        ], self::SITES, ['admin']);
        self::assertSame([Rules::FIELD_PRIMARY_HOST, 1, 4, 5], array_column($errors, 2));
    }

    public function testReservedSegmentsComeFromTheRouterConfiguration(): void
    {
        $config = require DRE_SITE_URLS_OMEKA_PATH . '/application/config/routes.config.php';
        $reserved = Rules::reservedSegments(array_replace_recursive($config['router']['routes'], [
            'dre-search' => ['options' => ['route' => '/dre-search/api/:action']],
            'site' => ['child_routes' => ['dre-data' => ['options' => ['route' => '/dre-data[/:file]']]]],
            'regex' => ['options' => ['regex' => '/(?<lang>[a-z]{2})/x']],
        ]));
        foreach (['admin', 'api', 'api-local', 'login', 'logout', 'install', 'maintenance', 'search', 'iiif-viewer', 'dre-search', 'files', 's', 'analytics', 'item', 'media', 'item-set', 'page', 'cross-site-search', 'dre-data'] as $segment) {
            self::assertContains($segment, $reserved, $segment);
        }
        self::assertNotContains('amira', $reserved);
    }
}
