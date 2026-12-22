<?php
declare(strict_types=1);

namespace DRESiteUrls\Test\Unit;

use DRESiteUrls\Settings\FormView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormViewTest extends TestCase
{
    private const STORED = [
        'enabled' => true,
        'primary_host' => 'data.example.org',
        'redirect_status' => 302,
        'sites' => [
            1 => ['host' => '', 'bare' => true],
            4 => ['host' => 'wm2w.example.org', 'bare' => false],
        ],
    ];

    public function testItShowsTheSavedSettings(): void
    {
        self::assertSame(self::STORED, FormView::values(self::STORED, null));
    }

    public function testARefusedFormIsShownAsItWasSent(): void
    {
        self::assertSame([
            'enabled' => false,
            'primary_host' => 'not a host',
            'redirect_status' => 301,
            'sites' => [
                1 => ['host' => 'x_y.example.org', 'bare' => true],
                4 => ['host' => '', 'bare' => false],
            ],
        ], FormView::values(self::STORED, [
            'enabled' => '0',
            'primary_host' => ' not a host ',
            'redirect_status' => '301',
            'sites' => [1 => ['host' => 'x_y.example.org', 'bare' => '1'], 4 => ['host' => ['nested'], 'bare' => '0'], 9 => 'junk'],
        ]));
    }

    /**
     * @return iterable<string, array{int, string, bool, bool, string}>
     */
    public static function states(): iterable
    {
        yield 'no rule' => [2, 'icdl', true, true, FormView::STATE_NONE];
        yield 'applied' => [1, 'amira', true, true, FormView::STATE_APPLIED];
        yield 'rules off' => [1, 'amira', true, false, FormView::STATE_OFF];
        yield 'private site' => [4, 'wm2w', false, true, FormView::STATE_PRIVATE];
        yield 'slug now reserved' => [1, 'API', true, true, FormView::STATE_RESERVED];
        yield 'a host does not mind the slug' => [4, 'api', true, true, FormView::STATE_APPLIED];
    }

    #[DataProvider('states')]
    public function testTheStateOfASavedRule(int $id, string $slug, bool $isPublic, bool $enabled, string $expected): void
    {
        self::assertSame($expected, FormView::state(['enabled' => $enabled] + self::STORED, $id, $slug, $isPublic, ['api']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, ?string, string, list<string>}>
     */
    public static function warnings(): iterable
    {
        yield 'all agree' => [[], 'https://data.example.org', 'data.example.org', []];
        yield 'Omeka 4.2 has no Server URL' => [[], null, 'data.example.org', []];
        yield 'Server URL empty' => [[], '', 'data.example.org', ['is empty']];
        yield 'Server URL from another host' => [[], 'http://web', 'data.example.org', ['names "web"']];
        yield 'primary host mistyped' => [[], null, 'daat.example.org', ['You are using "daat.example.org"']];
        yield 'rules off' => [['enabled' => false], 'https://data.example.org', 'other.example.org', []];
        yield 'no primary host yet' => [['primary_host' => ''], '', 'data.example.org', []];
    }

    /**
     * @param array<string, mixed> $stored
     * @param list<string> $expected
     */
    #[DataProvider('warnings')]
    public function testWhatAnAdministratorShouldLookAt(array $stored, ?string $serverUrl, string $currentHost, array $expected): void
    {
        $warnings = array_map(
            static fn (array $warning): string => vsprintf($warning[0], $warning[1]),
            FormView::warnings($stored + self::STORED, $serverUrl, $currentHost)
        );
        self::assertCount(count($expected), $warnings);
        foreach ($expected as $i => $text) {
            self::assertStringContainsString($text, $warnings[$i]);
        }
    }
}
