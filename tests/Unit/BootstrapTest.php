<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use Doctrine\DBAL\Connection;
use DRESiteUrls\Router\UrlMap;
use DRESiteUrls\Settings\Bootstrap;
use DRESiteUrls\Settings\Rules;
use DRESiteUrls\SiteUrls;
use Laminas\Http\PhpEnvironment\Request;
use Laminas\ServiceManager\ServiceManager;
use Laminas\View\Helper\ServerUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The rules as a request, or a background job, gets them from the stored
 * settings, the sites and where the request came in.
 */
final class BootstrapTest extends TestCase
{
    private const RULES = [
        'enabled' => true,
        'primary_host' => 'data.example.org',
        'redirect_status' => 301,
        'sites' => [
            1 => ['host' => '', 'bare' => true],
            4 => ['host' => 'wm2w.example.org', 'bare' => false],
        ],
    ];

    private const SITES = [
        ['id' => 1, 'slug' => 'amira', 'is_public' => 1],
        ['id' => 4, 'slug' => 'wm2w', 'is_public' => 1],
    ];

    /** @var array<string, mixed> */
    private array $server;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        UrlMap::reset();
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function services(array $settings, ?Connection $connection = null, ?ServerUrl $serverUrl = null): ServiceManager
    {
        if ($connection === null) {
            $connection = self::createStub(Connection::class);
            $connection->method('fetchAllAssociative')->willReturn(self::SITES);
        }
        $log = function (string $message): void {
            $this->logged[] = $message;
        };
        return new ServiceManager(['services' => [
            'Config' => ['router' => ['routes' => ['dre-search' => ['options' => ['route' => '/dre-search/api/:action']]]]],
            'Omeka\Settings' => new class ($settings) {
                /** @param array<string, mixed> $values */
                public function __construct(private array $values)
                {
                }

                public function get(string $id, mixed $default = null): mixed
                {
                    return $this->values[$id] ?? $default;
                }
            },
            'Omeka\Connection' => $connection,
            'Omeka\Logger' => new class ($log) {
                public function __construct(private \Closure $log)
                {
                }

                public function err(string $message): void
                {
                    ($this->log)($message);
                }
            },
            'ViewHelperManager' => new ServiceManager(['services' => ['ServerUrl' => $serverUrl ?? new ServerUrl()]]),
        ]]);
    }

    /**
     * @param array<string, string> $server
     */
    private function request(array $server): Request
    {
        $_SERVER = $server + ['REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/var/www/index.php', 'REQUEST_METHOD' => 'GET'];
        return new Request();
    }

    public function testARequestGetsTheRulesAndItsOwnAddress(): void
    {
        Bootstrap::configure(
            $this->services([Rules::SETTING => self::RULES]),
            $this->request(['HTTP_HOST' => 'wm2w.example.org:8080'])
        );
        self::assertTrue(UrlMap::isActive());
        self::assertTrue(UrlMap::onDedicatedHost());
        self::assertSame(301, UrlMap::redirectStatus());
        self::assertSame('http://data.example.org:8080/amira', UrlMap::siteBase('amira'));
        self::assertSame([], $this->logged);
    }

    /**
     * @return iterable<string, array{mixed, string, ?int, array{string, ?int}}>
     */
    public static function serverUrls(): iterable
    {
        yield 'no setting (Omeka 4.2)' => [null, 'http', 8080, ['http', 8080]];
        yield 'left empty' => ['', 'https', 443, ['https', 443]];
        yield 'https behind a proxy that hides TLS' => ['https://data.example.org', 'http', 80, ['https', 443]];
        yield 'https on its own port' => ['https://data.example.org:8443', 'http', 80, ['https', 8443]];
        yield 'http leaves the scheme to the request' => ['http://data.example.org', 'https', 443, ['https', 443]];
        yield 'http with a port' => ['http://data.localhost:8080', 'http', 80, ['http', 8080]];
        yield 'not a URL' => ['data.example.org', 'http', 80, ['http', 80]];
        yield 'another scheme' => ['ftp://data.example.org', 'http', 80, ['http', 80]];
    }

    /**
     * @param array{string, ?int} $expected
     */
    #[DataProvider('serverUrls')]
    public function testOmekasServerUrlSettingDecidesTheScheme(mixed $setting, string $scheme, ?int $port, array $expected): void
    {
        self::assertSame($expected, Bootstrap::schemeAndPort($setting, $scheme, $port));
    }

    public function testRedirectsUseTheServerUrlSettingsScheme(): void
    {
        Bootstrap::configure(
            $this->services([Rules::SETTING => self::RULES, 'server_url' => 'https://data.example.org']),
            $this->request(['HTTP_HOST' => 'data.example.org', 'SERVER_PORT' => '80'])
        );
        self::assertSame('https://wm2w.example.org/', UrlMap::siteBase('wm2w'));
    }

    /**
     * perform-job.php initialises the application, which runs this module's
     * bootstrap, and only then sets serverUrl() to the address the job was
     * started from.
     */
    public function testAJobsLinksFollowTheAddressCoreGivesItAfterwards(): void
    {
        $serverUrl = new ServerUrl();
        $request = $this->request([]);
        Bootstrap::configure($this->services([Rules::SETTING => self::RULES], null, $serverUrl), $request);
        self::assertNull(UrlMap::currentHost());
        // A script that never says: https, not the http PHP assumes.
        self::assertSame('https://wm2w.example.org/', UrlMap::siteBase('wm2w'));

        $serverUrl->setPort(443)->setScheme('https')->setHost('data.example.org');
        self::assertSame('https://wm2w.example.org/', UrlMap::siteBase('wm2w'));
        self::assertSame('https://data.example.org/amira', UrlMap::siteBase('amira'));

        $serverUrl->setPort(8080)->setScheme('http')->setHost('data.example.org');
        self::assertSame('http://wm2w.example.org:8080/', UrlMap::siteBase('wm2w'));
    }

    public function testTheContractAnswersAsCoreWhileTheRulesAreOff(): void
    {
        $services = $this->services([Rules::SETTING => ['enabled' => false] + self::RULES]);
        Bootstrap::configure($services, $this->request(['HTTP_HOST' => 'data.example.org', 'HTTPS' => 'on']));
        $contract = new SiteUrls();
        self::assertFalse($contract->isActive());
        self::assertNull($contract->homeHost('amira'));
        self::assertSame('https://data.example.org/s/amira', $contract->siteUrl('amira'));
        self::assertSame('/s/amira', $contract->siteUrl('amira', false));

        $serverUrl = (new ServerUrl())->setPort(443)->setScheme('https')->setHost('data.example.org');
        Bootstrap::configure($this->services([], null, $serverUrl), $this->request([]));
        self::assertSame('https://data.example.org/s/amira', $contract->siteUrl('amira'));
    }

    public function testAFailureIsLoggedAndLeavesCoresAddresses(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willThrowException(new RuntimeException('no such table'));
        Bootstrap::configure(
            $this->services([Rules::SETTING => self::RULES], $connection),
            $this->request(['HTTP_HOST' => 'data.example.org'])
        );
        self::assertFalse(UrlMap::isActive());
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('no such table', $this->logged[0]);
    }

    public function testASiteRenamedToATopLevelPathKeepsCoresAddress(): void
    {
        foreach (['dre-search', 'Item'] as $slug) {
            $connection = self::createStub(Connection::class);
            $connection->method('fetchAllAssociative')->willReturn([['id' => 1, 'slug' => $slug, 'is_public' => 1], self::SITES[1]]);
            Bootstrap::configure(
                $this->services([Rules::SETTING => self::RULES], $connection),
                $this->request(['HTTP_HOST' => 'data.example.org'])
            );
            self::assertTrue(UrlMap::isActive());
            self::assertSame('/s/' . $slug, UrlMap::prefixFor($slug));
        }
    }

    public function testNoQueryIsMadeWhileTheRulesAreOff(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        Bootstrap::configure($this->services([], $connection), $this->request(['HTTP_HOST' => 'data.example.org']));
        self::assertFalse(UrlMap::isActive());
    }
}
