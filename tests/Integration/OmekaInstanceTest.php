<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Integration;

use DOMDocument;
use DOMXPath;
use DRESiteUrls\Settings\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The module in a running Omeka S: installed by Omeka's own module manager,
 * behind PHP's web server, with a real database, session and theme.
 *
 * The unit suite builds the router and the helpers by hand, so it cannot see
 * what lies between them: v0.1.0 could not be installed, and the admin
 * redirect ran after Omeka's own. This suite asks the instance what a visitor
 * would.
 *
 * It needs OMEKA_INSTANCE, an unpacked release with this module in
 * modules/DRESiteUrls and config/database.ini naming an EMPTY database, into
 * which it installs Omeka (README.md, Development).
 */
final class OmekaInstanceTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $root = '';
    private static string $password = '';
    private static int $port = 0;
    /** What the instance holds now, so that each test sets only what differs. */
    private static ?string $settings = null;

    /** @var array{sites: array<string, int>, item: int, state: string, omeka: string} */
    private static array $instance;

    public static function setUpBeforeClass(): void
    {
        $root = getenv('OMEKA_INSTANCE');
        if (!is_string($root) || !is_file($root . '/bootstrap.php')) {
            throw new RuntimeException('Set OMEKA_INSTANCE to a prepared Omeka S tree (see README.md, Development).');
        }
        self::$root = $root;
        self::$password = bin2hex(random_bytes(12));
        /** @var array{sites: array<string, int>, item: int, state: string, omeka: string} $instance */
        $instance = self::instance('install');
        self::$instance = $instance;

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $log = ['file', tempnam(sys_get_temp_dir(), 'omeka-instance'), 'w'];
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', $root, dirname(__DIR__) . '/fixtures/instance-router.php'],
            [1 => $log, 2 => $log],
            $pipes
        );
        self::assertIsResource($server);
        self::$server = $server;
        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', self::$port, $code, $message, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(100_000);
        }
        self::fail('The web server did not start: ' . file_get_contents($log[1]));
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
    }

    protected function setUp(): void
    {
        self::settings();
    }

    /** @return array<string, mixed> */
    private static function instance(string $command, string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/fixtures/instance.php', self::$root, $command, ...array_values($arguments)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['INSTANCE_PASSWORD' => self::$password] + getenv()
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start PHP.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException($command . ': ' . $stderr . $stdout);
        }
        return json_decode($stdout, true, 16, JSON_THROW_ON_ERROR);
    }

    /**
     * wm2w on its own host, amira without /s/, icdl as in core, draft private
     * with a rule that waits.
     *
     * @param array<string, mixed> $rules
     */
    private static function settings(array $rules = [], string $serverUrl = ''): void
    {
        $sites = self::$instance['sites'];
        $settings = json_encode([
            Rules::SETTING => $rules + [
                'enabled' => true,
                'primary_host' => 'data.localhost',
                'redirect_status' => 302,
                'sites' => [
                    $sites['amira'] => ['host' => '', 'bare' => true],
                    $sites['wm2w'] => ['host' => 'wm2w.localhost', 'bare' => false],
                    $sites['draft'] => ['host' => 'draft.localhost', 'bare' => false],
                ],
            ],
            'server_url' => $serverUrl,
        ], JSON_THROW_ON_ERROR);
        if ($settings !== self::$settings) {
            self::instance('set', $settings);
            self::$settings = $settings;
        }
    }

    /**
     * @param array<string, string> $cookies Read and updated.
     * @param array<mixed>|null $post
     * @return array{status: int, location: ?string, body: string}
     */
    private static function request(string $host, string $path, array &$cookies = [], ?array $post = null): array
    {
        $headers = ['Host: ' . $host . '.localhost:' . self::$port, 'Connection: close'];
        if ($cookies !== []) {
            $headers[] = 'Cookie: ' . http_build_query($cookies, '', '; ');
        }
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create(['http' => [
            'method' => $post === null ? 'GET' : 'POST',
            'header' => $headers,
            'content' => $post === null ? '' : http_build_query($post),
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 30,
        ]]);
        $body = (string) file_get_contents('http://127.0.0.1:' . self::$port . $path, false, $context);
        $status = 0;
        $location = null;
        foreach (http_get_last_response_headers() ?? [] as $header) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $header, $m) === 1) {
                $status = (int) $m[1];
            } elseif (preg_match('#^Location: (.+)$#i', $header, $m) === 1) {
                $location = $m[1];
            } elseif (preg_match('#^Set-Cookie: ([^=]+)=([^;]*)#i', $header, $m) === 1) {
                $cookies[$m[1]] = urldecode($m[2]);
            }
        }
        return ['status' => $status, 'location' => $location, 'body' => $body];
    }

    private static function expand(string $text): string
    {
        return strtr($text, ['{port}' => ':' . self::$port, '{item}' => (string) self::$instance['item']]);
    }

    public function testOmekaInstallsTheModule(): void
    {
        self::assertSame('active', self::$instance['state']);
    }

    /**
     * @return iterable<string, array{string, string, int, ?string}>
     */
    public static function visits(): iterable
    {
        yield 'a site at the root of its host' => ['wm2w', '/', 200, null];
        yield 'its item' => ['wm2w', '/item/{item}', 200, null];
        yield 'its browse page' => ['wm2w', '/item', 200, null];
        yield 'a site without /s/' => ['data', '/amira', 200, null];
        yield 'its item without /s/' => ['data', '/amira/item/{item}', 200, null];
        yield 'a site the rules do not name' => ['data', '/s/icdl/item/{item}', 200, null];
        yield 'an old address keeps its query byte for byte' => ['data', '/s/amira/item/{item}?page=2&x%5B%5D=a+b%20c', 302, 'http://data.localhost{port}/amira/item/{item}?page=2&x%5B%5D=a+b%20c'];
        yield 'an old address of a site with a host' => ['data', '/s/wm2w/item/{item}', 302, 'http://wm2w.localhost{port}/item/{item}'];
        yield 'a closing slash' => ['data', '/amira/', 302, 'http://data.localhost{port}/amira'];
        yield 'a closing slash on an old address' => ['data', '/s/amira/item/?page=2', 302, 'http://data.localhost{port}/amira/item?page=2'];
        yield 'another site on a site\'s host' => ['wm2w', '/s/icdl/item/{item}', 302, 'http://data.localhost{port}/s/icdl/item/{item}'];
        yield 'the admin on a site\'s host' => ['wm2w', '/admin/item?page=3', 302, 'http://data.localhost{port}/admin/item?page=3'];
        yield 'logging in on a site\'s host' => ['wm2w', '/login', 302, 'http://data.localhost{port}/login'];
        yield 'a private site on a site\'s host' => ['wm2w', '/s/draft', 302, 'http://data.localhost{port}/s/draft'];
        yield 'a private site is private' => ['data', '/s/draft', 404, null];
        yield 'a private site\'s own host waits' => ['draft', '/item/{item}', 404, null];
        yield 'the API on a site\'s host' => ['wm2w', '/api/items/{item}', 200, null];
        yield 'an unknown host is served' => ['web', '/s/icdl', 200, null];
    }

    #[DataProvider('visits')]
    public function testWhatAVisitorGets(string $host, string $path, int $status, ?string $location): void
    {
        $response = self::request($host, self::expand($path));
        self::assertSame($status, $response['status'], $response['body']);
        self::assertSame($location === null ? null : self::expand($location), $response['location']);
    }

    public function testTheAdminOnThePrimaryHostAsksToLogIn(): void
    {
        $response = self::request('data', '/admin/item');
        self::assertSame(302, $response['status']);
        self::assertStringEndsWith('/login', (string) $response['location']);
    }

    public function testNothingChangesWhileTheRulesAreOff(): void
    {
        self::settings(['enabled' => false]);
        self::assertSame(200, self::request('data', '/s/amira')['status']);
        self::assertSame(404, self::request('data', '/amira')['status']);
        $site = json_decode(self::request('data', '/api/sites/' . self::$instance['sites']['amira'])['body'], true);
        self::assertSame(self::expand('http://data.localhost{port}/s/amira'), $site['o-module-dre-site-urls:url']);
    }

    public function testTheApiPublishesEachSitesAddress(): void
    {
        foreach (['amira' => 'http://data.localhost{port}/amira', 'wm2w' => 'http://wm2w.localhost{port}/', 'icdl' => 'http://data.localhost{port}/s/icdl'] as $slug => $url) {
            $site = json_decode(self::request('data', '/api/sites/' . self::$instance['sites'][$slug])['body'], true);
            self::assertSame(self::expand($url), $site['o-module-dre-site-urls:url']);
        }
    }

    public function testARecordHasOneIdentifierOnEveryHost(): void
    {
        foreach (['', self::expand('http://data.localhost{port}')] as $serverUrl) {
            self::settings([], $serverUrl);
            foreach (['data', 'wm2w'] as $host) {
                $item = json_decode(self::request($host, self::expand('/api/items/{item}'))['body'], true);
                self::assertSame(self::expand('http://data.localhost{port}/api/items/{item}'), $item['@id'], $host . ' ' . $serverUrl);
            }
        }
    }

    public function testRedirectsFollowOmekasServerUrl(): void
    {
        self::settings([], 'https://data.localhost');
        $response = self::request('data', '/s/wm2w');
        self::assertSame('https://wm2w.localhost/', $response['location']);
    }

    public function testASiteRenamedToATopLevelPathStaysReachable(): void
    {
        $id = (string) self::$instance['sites']['amira'];
        self::instance('rename', $id, 'api');
        try {
            self::assertSame(200, self::request('data', '/s/api')['status']);
        } finally {
            self::instance('rename', $id, 'amira');
        }
    }

    public function testABackgroundJobBuildsTheSameAddresses(): void
    {
        $links = self::instance('job', 'https://data.localhost');
        $expected = [
            'amira' => 'https://data.localhost/amira',
            'icdl' => 'https://data.localhost/s/icdl',
            'wm2w' => 'https://wm2w.localhost/',
        ];
        foreach ($expected as $slug => $url) {
            self::assertSame($url, $links['site'][$slug]);
            self::assertSame($url, $links['contract'][$slug]);
        }
        self::assertSame(self::expand('https://wm2w.localhost/item/{item}'), $links['item']);
    }

    /**
     * @param array<string, string> $cookies
     */
    private static function page(string $path, array &$cookies): DOMXPath
    {
        $response = self::request('data', $path, $cookies);
        self::assertSame(200, $response['status'], $path . ' ' . $response['location']);
        return self::parse($response['body']);
    }

    private static function parse(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        return new DOMXPath($document);
    }

    private static function attribute(DOMXPath $page, string $query): string
    {
        return (string) $page->evaluate('string(' . $query . ')');
    }

    public function testTheSettingsForm(): void
    {
        self::settings(['enabled' => false, 'sites' => []]);
        self::$settings = null; // The form writes them too.
        $cookies = [];
        $csrf = self::attribute(self::page('/login', $cookies), '//input[@name="loginform_csrf"]/@value');
        $login = self::request('data', '/login', $cookies, ['email' => 'admin@example.org', 'password' => self::$password, 'loginform_csrf' => $csrf]);
        self::assertSame(302, $login['status'], $login['body']);

        $path = '/admin/module/configure?id=DRESiteUrls';
        $page = self::page($path, $cookies);
        self::assertSame(1, $page->query('//link[contains(@href, "DRESiteUrls/asset/css/config-form.css")]')->length);
        self::assertSame('data.localhost', self::attribute($page, '//input[@name="primary_host"]/@value'));

        ['amira' => $amira, 'wm2w' => $wm2w, 'draft' => $draft] = self::$instance['sites'];
        $form = static fn (DOMXPath $page, string $primary, string $draftHost): array => [
            'module_DRESiteUrls_configure_csrf' => self::attribute($page, '//input[@name="module_DRESiteUrls_configure_csrf"]/@value'),
            'enabled' => '1',
            'primary_host' => $primary,
            'redirect_status' => '301',
            'sites' => [
                $amira => ['host' => '', 'bare' => '1'],
                $wm2w => ['host' => 'wm2w.localhost', 'bare' => '0'],
                $draft => ['host' => $draftHost, 'bare' => '0'],
            ],
        ];

        // Refused: nothing is saved, and nothing typed is lost.
        $refused = self::request('data', $path, $cookies, $form($page, 'data.localhost', 'not a host'));
        self::assertSame(200, $refused['status']);
        $page = self::parse($refused['body']);
        self::assertSame('wm2w.localhost', self::attribute($page, "//input[@name='sites[{$wm2w}][host]']/@value"));
        self::assertSame('not a host', self::attribute($page, "//input[@name='sites[{$draft}][host]']/@value"));
        self::assertSame('true', self::attribute($page, "//input[@name='sites[{$draft}][host]']/@aria-invalid"));
        self::assertSame(1, $page->query("//input[@type='checkbox'][@name='sites[{$amira}][bare]'][@checked]")->length);
        self::assertSame('301', self::attribute($page, '//select[@name="redirect_status"]/option[@selected]/@value'));
        $described = self::attribute($page, "//input[@name='sites[{$draft}][host]']/@aria-describedby");
        self::assertStringContainsString('not a host', self::attribute($page, "//*[@id='{$described}']"));
        self::assertSame(404, self::request('data', '/amira')['status']);

        // Refused: the host in use given to a site, with the primary host mistyped.
        $refused = self::request('data', $path, $cookies, $form($page, 'daat.localhost', 'data.localhost'));
        $page = self::parse($refused['body']);
        self::assertSame('true', self::attribute($page, '//input[@name="primary_host"]/@aria-invalid'));
        self::assertSame(404, self::request('data', '/amira')['status']);

        // Saved.
        $saved = self::request('data', $path, $cookies, $form($page, 'data.localhost', 'draft.localhost'));
        self::assertSame(302, $saved['status'], $saved['body']);
        self::assertSame(301, self::request('data', '/s/amira')['status']);
        $page = self::page($path, $cookies);
        $hrefs = [];
        foreach ($page->query('//a[contains(@class, "public-address")]') as $link) {
            $hrefs[] = $link->getAttribute('href');
        }
        self::assertSame(array_map(self::expand(...), [
            'http://data.localhost{port}/amira',
            'http://data.localhost{port}/s/draft',
            'http://data.localhost{port}/s/icdl',
            'http://wm2w.localhost{port}/',
        ]), $hrefs);
        self::assertStringContainsString('the site is private', self::attribute($page, "//tr[.//input[@name='sites[{$draft}][host]']]"));
        // Omeka S 4.3 added the setting the first warning is about.
        self::assertSame(
            version_compare(self::$instance['omeka'], '4.3.0', '>='),
            str_contains(self::attribute($page, '//ul[@id="dre-site-urls-warnings"]'), 'Server URL')
        );
    }
}
