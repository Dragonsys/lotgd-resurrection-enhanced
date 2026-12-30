<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The Game List (maintenance task 137, issue #163; lib/game_list.php): the listing built to the shared protocol's format 1
 * (Dragonsys/realmforge docs/GAME_LIST.md) from the stored choices and the live facts, checked field by field; the checks
 * on what an administrator types (the description, the list's address); the game's address, which comes from the
 * serverurl setting only and answers nothing but https on the standard port; and the sample server rules, which send
 * that one address to the game before they refuse dot paths. The answer's headers, the 404 cases, the admin page and the
 * footer link over HTTP are tests/tooling/test_game_list_http.py.
 */
final class GameListTest extends TestCase
{
    /** The settings of a game that opted in, as the table holds them (text). */
    private const array LISTED = [
        'game_list_enabled' => '1', 'game_list_players' => '1', 'game_list_active' => '1', 'game_list_address' => 'https://games.dragonsys.org',
        'game_list_changed' => '1798000000', 'serverurl' => 'https://game.example.org/', 'mailfromname' => 'Legend of the Green Dragon',
        'allowcreation' => '1', 'daysperday' => '4', 'turns' => '10',
    ];

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/game_list.php';
    }

    /** @return array<string, mixed> */
    private static function listing(array $settings = [], string $description = 'A friendly realm.', int $players = 42, int $active = 17): array
    {
        $values = resurrection_game_list_values($settings + self::LISTED, $description);
        $listing = resurrection_game_list_build($values, ['players' => $players, 'active_players' => $active], 1798100000);
        self::assertNotNull($listing);
        return $listing;
    }

    public function testTheListingHasTheFieldsOfFormatOneAndNoOthers(): void
    {
        $listing = self::listing();
        self::assertSame(['format', 'url', 'name', 'description', 'language', 'engine', 'signup_open', 'players', 'active_players', 'icon', 'updated_at', 'extra'],
            array_keys($listing));
        self::assertSame(1, $listing['format']);
        self::assertSame('https://game.example.org', $listing['url']);
        self::assertSame('Legend of the Green Dragon', $listing['name']);
        self::assertSame('A friendly realm.', $listing['description']);
        self::assertSame('en', $listing['language']);
        // The engine key is kept for good: the list groups games by it. The version carries no -dev, as the list requires.
        $version = preg_replace('/-.*$/', '', \Resurrection\Version::CURRENT);
        self::assertSame(['key' => 'logd', 'name' => 'Legend of the Green Dragon', 'version' => $version], $listing['engine']);
        self::assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', $listing['engine']['version']);
        self::assertTrue($listing['signup_open']);
        self::assertSame(42, $listing['players']);
        self::assertSame(17, $listing['active_players']);
        self::assertMatchesRegularExpression('#\Ahttps://game\.example\.org/assets/brand/favicon\.png\?v=[0-9a-f]{8}\z#', $listing['icon']);
        self::assertSame('https://game.example.org/assets/brand/favicon.png?v=' . substr((string)hash_file('sha256', dirname(__DIR__, 2) . '/assets/brand/favicon.png'), 0, 8), $listing['icon']);
        self::assertSame('2026-12-23T04:26:40Z', $listing['updated_at']);
        self::assertSame(['Game days a day' => '4', 'Forest fights a day' => '10'], $listing['extra']);
        // The engine has one game and no rounds: neither field is there.
        self::assertArrayNotHasKey('game', $listing);
        self::assertArrayNotHasKey('round', $listing);
    }

    public function testEveryFieldMeetsTheProtocolsLimits(): void
    {
        foreach ([self::listing(), self::listing(['game_list_players' => '0', 'game_list_active' => '0', 'mailfromname' => str_repeat('é', 200), 'allowcreation' => '0'], str_repeat('é', 500))] as $listing) {
            self::assertMatchesRegularExpression('#\Ahttps://[^/:]+(/[A-Za-z0-9._~%/+-]*)?\z#', $listing['url']);
            self::assertLessThanOrEqual(255, strlen($listing['url']));
            self::assertGreaterThanOrEqual(1, mb_strlen($listing['name']));
            self::assertLessThanOrEqual(80, mb_strlen($listing['name']));
            self::assertGreaterThanOrEqual(1, mb_strlen($listing['description']));
            self::assertLessThanOrEqual(500, mb_strlen($listing['description']));
            self::assertMatchesRegularExpression('/\A[a-z]{2,3}(-[A-Za-z0-9]+)*\z/', $listing['language']);
            self::assertMatchesRegularExpression('/\A[a-z0-9][a-z0-9-]{0,39}\z/', $listing['engine']['key']);
            self::assertLessThanOrEqual(80, mb_strlen($listing['engine']['name']));
            self::assertIsBool($listing['signup_open']);
            self::assertMatchesRegularExpression('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $listing['updated_at']);
            self::assertLessThanOrEqual(8, count($listing['extra']));
            foreach ($listing['extra'] as $name => $value) {
                self::assertLessThanOrEqual(32, mb_strlen((string)$name));
                self::assertLessThanOrEqual(100, mb_strlen($value));
            }
            foreach ([$listing['name'], $listing['engine']['name'], ...array_keys($listing['extra']), ...array_values($listing['extra'])] as $text) {
                self::assertTrue(resurrection_game_list_plain((string)$text), $text);
            }
            // Under 16 KB, with the largest description a person can write (500 characters of up to four bytes each).
            self::assertLessThan(16384, strlen(resurrection_game_list_json($listing)));
            self::assertSame([], resurrection_game_list_listing_problems($listing));
        }
        $worst = self::listing([], str_repeat("\u{1F409}", 500));
        self::assertLessThan(16384, strlen(resurrection_game_list_json($worst)));
        self::assertLessThan(4096, strlen(resurrection_game_list_json($worst)));
    }

    public function testTheCountsAreSentAsTheAdminChoseEachOnItsOwn(): void
    {
        // Two switches, each a number or null on its own (games-list 0.4.0): all four combinations are listings the list takes.
        foreach ([[true, true, 42, 17], [true, false, 42, null], [false, true, null, 17], [false, false, null, null]] as [$total, $active, $players, $activePlayers]) {
            $values = resurrection_game_list_values(['game_list_players' => $total ? '1' : '0', 'game_list_active' => $active ? '1' : '0'] + self::LISTED, 'x');
            self::assertSame([$total, $active], [$values['show_total'], $values['show_active']]);
            $listing = resurrection_game_list_build($values, ['players' => $players, 'active_players' => $activePlayers], 1798100000);
            self::assertNotNull($listing);
            // Both keys are always there: a hidden count is null, never left out.
            self::assertArrayHasKey('players', $listing);
            self::assertArrayHasKey('active_players', $listing);
            self::assertSame([$players, $activePlayers], [$listing['players'], $listing['active_players']]);
            self::assertSame([], resurrection_game_list_listing_problems($listing), json_encode([$total, $active]));
        }
        self::assertSame(['players' => null, 'active_players' => null], resurrection_game_list_counts(false, false, 1798100000), 'both hidden: no query');
        self::assertStringContainsString('"players":42,"active_players":null', resurrection_game_list_json(['players' => 42, 'active_players' => null]));
        // On by default: a missing setting shows them.
        $none = resurrection_game_list_values(['game_list_enabled' => '1'], 'x');
        self::assertSame([true, true], [$none['show_total'], $none['show_active']]);
    }

    public function testTheListingMeetsTheHandoutsLimitsAndABrokenOneIsNamed(): void
    {
        $good = self::listing();
        self::assertSame([], resurrection_game_list_listing_problems($good));
        $broken = [
            'format' => [['format' => 2] + $good, 'format'],
            'url with a port' => [['url' => 'https://game.example.org:8443'] + $good, 'url'],
            'url with a trailing slash' => [['url' => 'https://game.example.org/'] + $good, 'url'],
            'url in capitals' => [['url' => 'https://Game.example.org'] + $good, 'url'],
            'url over 255' => [['url' => 'https://' . str_repeat('a', 250) . '.org'] + $good, 'url'],
            'blank name' => [['name' => '   '] + $good, 'name'],
            'name over 80' => [['name' => str_repeat('a', 81)] + $good, 'name'],
            'name with a line break' => [['name' => "a\nb"] + $good, 'name'],
            'empty description' => [['description' => ''] + $good, 'description'],
            'description over 500' => [['description' => str_repeat('a', 501)] + $good, 'description'],
            'description with a direction mark' => [['description' => "a \u{202E}b"] + $good, 'description'],
            'language of one letter' => [['language' => 'e'] + $good, 'language'],
            'language with a space' => [['language' => 'en us'] + $good, 'language'],
            'reserved engine key' => [['engine' => ['key' => 'join'] + $good['engine']] + $good, 'engine.key'],
            'engine key in capitals' => [['engine' => ['key' => 'LoGD'] + $good['engine']] + $good, 'engine.key'],
            'engine version with a suffix' => [['engine' => ['version' => '1.9.0-dev'] + $good['engine']] + $good, 'engine.version'],
            'engine version with two parts' => [['engine' => ['version' => '1.9'] + $good['engine']] + $good, 'engine.version'],
            'signup as text' => [['signup_open' => 'yes'] + $good, 'signup_open'],
            'players as text' => [['players' => '42'] + $good, 'players'],
            'players as a fraction' => [['players' => 17.0] + $good, 'players'],
            'players negative' => [['players' => -1] + $good, 'players'],
            'players over a billion' => [['players' => 1000000001] + $good, 'players'],
            'active more than players' => [['players' => 5, 'active_players' => 6] + $good, 'active_players'],
            'icon on another host' => [['icon' => 'https://other.example.org/assets/brand/favicon.png?v=1'] + $good, 'icon'],
            'icon that is not https' => [['icon' => 'http://game.example.org/assets/brand/favicon.png?v=1'] + $good, 'icon'],
            'icon on a port' => [['icon' => 'https://game.example.org:8443/assets/brand/favicon.png?v=1'] + $good, 'icon'],
            'icon that is an SVG' => [['icon' => 'https://game.example.org/assets/brand/favicon.svg?v=1'] + $good, 'icon'],
            'icon with a space' => [['icon' => 'https://game.example.org/my icon.png'] + $good, 'icon'],
            'time without a Z' => [['updated_at' => '2026-12-21T10:00:00'] + $good, 'updated_at'],
            'nine facts' => [['extra' => array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'], 'x')] + $good, 'extra'],
            'a fact value over 100' => [['extra' => ['a' => str_repeat('x', 101)]] + $good, 'extra'],
            'a fact name over 32' => [['extra' => [str_repeat('x', 33) => 'a']] + $good, 'extra'],
        ];
        foreach ($broken as $label => [$listing, $field]) {
            $problems = resurrection_game_list_listing_problems($listing);
            self::assertNotSame([], $problems, $label);
            self::assertStringStartsWith($field . ':', $problems[0], $label);
        }
        // Without the keys the list needs, and with a count key left out (null hides it; leaving it out is an error).
        $noCount = $good;
        unset($noCount['active_players']);
        self::assertStringStartsWith('active_players:', resurrection_game_list_listing_problems($noCount)[0]);
        // A game ships no icon: the field is simply not there, and that is valid.
        $without = resurrection_game_list_build(resurrection_game_list_values(self::LISTED, 'x'), ['players' => 1, 'active_players' => 1], 1798100000, '/nonexistent/assets/brand/favicon.png');
        self::assertNotNull($without);
        self::assertArrayNotHasKey('icon', $without);
        self::assertSame([], resurrection_game_list_listing_problems($without));
        // A different picture is a different version, and the same picture the same one.
        $directory = sys_get_temp_dir() . '/game-list-icon-' . bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            file_put_contents($directory . '/a.png', 'one');
            file_put_contents($directory . '/b.png', 'two');
            file_put_contents($directory . '/c.png', 'one');
            $icon = static fn (string $file): ?string => resurrection_game_list_icon('https://game.example.org', $directory . '/' . $file);
            self::assertNotSame($icon('a.png'), $icon('b.png'));
            self::assertSame($icon('a.png'), $icon('c.png'));
            self::assertMatchesRegularExpression('#\Ahttps://game\.example\.org/assets/brand/favicon\.png\?v=[0-9a-f]{8}\z#', (string)$icon('a.png'));
        } finally {
            array_map('unlink', glob($directory . '/*') ?: []);
            rmdir($directory);
        }
        // The favicon the game ships is a PNG, which the list reads (SVG it refuses).
        self::assertSame("\x89PNG", substr((string)file_get_contents(dirname(__DIR__, 2) . '/assets/brand/favicon.png'), 0, 4));
    }

    public function testSignupFollowsAllowNewSignUpsAndDefaultsAreSafe(): void
    {
        self::assertFalse(self::listing(['allowcreation' => '0'])['signup_open']);
        self::assertFalse(self::listing(['allowcreation' => ''])['signup_open']);
        self::assertTrue(self::listing(['allowcreation' => '1'])['signup_open']);
        $none = resurrection_game_list_values(['serverurl' => 'https://game.example.org/', 'game_list_enabled' => '1'], 'x');
        self::assertTrue($none['signup_open'], 'a game with no row for it is open, as create.php reads it');
        self::assertSame([4, 10], [$none['days_per_day'], $none['turns']]);
        // Values that cannot be numbers fall back to the defaults the code reads.
        $bad = resurrection_game_list_values(['daysperday' => '99', 'turns' => 'many', 'game_list_changed' => '-5'], null);
        self::assertSame([4, 10, 0], [$bad['days_per_day'], $bad['turns'], $bad['changed']]);
    }

    public function testTheUpdatedTimeIsTheLastChangeOrTheTimeNow(): void
    {
        self::assertSame('2026-12-23T04:26:40Z', self::listing(['game_list_changed' => '1798000000'])['updated_at']);
        self::assertSame(gmdate('Y-m-d\TH:i:s\Z', 1798100000), self::listing(['game_list_changed' => '0'])['updated_at']);
    }

    public function testTheGamesNameIsItsMailNameOrTheGamesOwn(): void
    {
        self::assertSame('Legend of the Green Dragon', resurrection_game_list_name(''));
        self::assertSame('Dragonroost Realm', resurrection_game_list_name("  Dragonroost \n Realm "));
        self::assertSame(80, mb_strlen(resurrection_game_list_name(str_repeat('é', 200))));
        // Text the list would refuse is never sent: the default name takes its place.
        self::assertSame('Legend of the Green Dragon', resurrection_game_list_name("Realm\x07"));
        self::assertSame('Legend of the Green Dragon', resurrection_game_list_name("Realm \u{202E}evil"));
        self::assertSame('Legend of the Green Dragon', resurrection_game_list_name("Realm \xFF"));
    }

    public function testTheGamesAddressComesFromServerurlAndIsHttpsOnTheStandardPort(): void
    {
        self::assertSame('https://game.example.org', resurrection_game_list_game_url('https://game.example.org/'));
        self::assertSame('https://game.example.org', resurrection_game_list_game_url('https://game.example.org'));
        self::assertSame('https://example.org/lotgd', resurrection_game_list_game_url('https://example.org/lotgd/'), 'a game in a sub-folder');
        foreach (['', '   ', 'http://game.example.org/', 'https://game.example.org:8443/', 'https://game.example.org:443/', 'game.example.org',
                  'https://', 'https://user@game.example.org/', 'https://game.example.org/?x=1', 'ftp://game.example.org/', "https://game.example.org/\x00",
                  'https://' . str_repeat('a', 250) . '.org/'] as $bad) {
            self::assertNull(resurrection_game_list_game_url($bad), $bad);
        }
        // No game address: nothing to list, whatever else is set.
        self::assertNull(resurrection_game_list_build(resurrection_game_list_values(['serverurl' => ''] + self::LISTED, 'x'), ['players' => 1, 'active_players' => 1], 1));
        self::assertNull(resurrection_game_list_build(resurrection_game_list_values(['serverurl' => 'http://game.example.org/'] + self::LISTED, 'x'), ['players' => 1, 'active_players' => 1], 1));
    }

    public function testTheGameIsListedOnlyWhenOptedInWithADescriptionAndAnAddress(): void
    {
        $listed = static fn (array $settings, ?string $description): bool => resurrection_game_list_listed(resurrection_game_list_values($settings + self::LISTED, $description));
        self::assertTrue($listed([], 'A realm.'));
        self::assertFalse($listed(['game_list_enabled' => '0'], 'A realm.'), 'off is not listed');
        self::assertFalse($listed(['game_list_enabled' => ''], 'A realm.'));
        self::assertFalse(resurrection_game_list_listed(resurrection_game_list_values(['serverurl' => 'https://game.example.org/'], 'A realm.')), 'no row is off');
        self::assertFalse($listed([], null), 'no description');
        self::assertFalse($listed([], " \n "), 'a blank description');
        self::assertFalse($listed(['serverurl' => ''], 'A realm.'));
        self::assertFalse($listed(['serverurl' => 'http://game.example.org/'], 'A realm.'));
        $off = resurrection_game_list_values(['game_list_enabled' => '0'] + self::LISTED, 'A realm.');
        self::assertNull(resurrection_game_list_build($off, ['players' => 1, 'active_players' => 1], 1));
    }

    public function testTheDescriptionIsOneToFiveHundredCharactersOfPlainText(): void
    {
        self::assertNull(resurrection_game_list_description_problem('A realm.', true));
        self::assertNull(resurrection_game_list_description_problem(str_repeat('é', 500), true), '500 characters, not 500 bytes');
        self::assertNull(resurrection_game_list_description_problem("Two lines\nand a\ttab.", true));
        self::assertNull(resurrection_game_list_description_problem('', false), 'empty is fine while the game is not listed');
        self::assertStringContainsString('is needed while the game is listed', (string)resurrection_game_list_description_problem('', true));
        self::assertStringContainsString('longer than 500', (string)resurrection_game_list_description_problem(str_repeat('a', 501), true));
        foreach (["bell\x07", "nul\x00", "esc\x1B", "del\x7F", "c1\u{0085}", "bidi \u{202E}text", "isolate \u{2066}text", "mark \u{200F}text", "arabic \u{061C}mark", "bad \xFF utf8"] as $bad) {
            self::assertStringContainsString('plain text', (string)resurrection_game_list_description_problem($bad, true), bin2hex($bad));
        }
        self::assertSame("a\nb", resurrection_game_list_clean_description("  a\r\nb\r\n\r\n"));
        self::assertSame('', resurrection_game_list_clean_description(null));
        self::assertSame('', resurrection_game_list_clean_description(['x']));
    }

    public function testTheListsAddressIsHttpsOrAListOnThisComputer(): void
    {
        foreach (['https://games.dragonsys.org', 'https://games.dragonsys.org/', 'https://list.example.net:8443', 'https://localhost', 'http://127.0.0.1:8080', 'http://localhost:8086', 'http://[::1]:9000'] as $good) {
            self::assertNull(resurrection_game_list_address_problem(resurrection_game_list_normalize_address($good)), $good);
        }
        foreach (['', 'games.dragonsys.org', 'http://games.dragonsys.org', 'http://example.org:8080', 'http://127.0.0.1.evil.org', 'http://localhost.evil.org', 'http://127.0.0.1/list', 'ftp://games.dragonsys.org', 'https://',
                  'https://games.dragonsys.org/list', 'https://games.dragonsys.org?x=1', 'https://games.dragonsys.org#top', 'https://user:pass@games.dragonsys.org',
                  'https://games dragonsys.org', 'https://games.dragonsys.org"', 'https://' . str_repeat('a', 250) . '.org'] as $bad) {
            self::assertNotNull(resurrection_game_list_address_problem(resurrection_game_list_normalize_address($bad)), $bad);
        }
        self::assertSame('https://games.dragonsys.org', resurrection_game_list_normalize_address('https://games.dragonsys.org/'));
        // A stored address that is not good reads as the default, never as itself.
        self::assertSame('https://games.dragonsys.org', resurrection_game_list_values(['game_list_address' => 'http://evil.example'], null)['address']);
        self::assertSame('https://games.dragonsys.org', resurrection_game_list_values([], null)['address']);
        self::assertSame('https://list.example.net', resurrection_game_list_values(['game_list_address' => 'https://list.example.net/'], null)['address']);
    }

    public function testASaveIsRefusedWithTheProblemOfEachBadField(): void
    {
        $values = ['game_url' => 'https://game.example.org'];
        $input = ['enabled' => '1', 'show_total' => '1', 'show_active' => '1', 'description' => 'A realm.', 'address' => 'https://games.dragonsys.org'];
        self::assertSame([], resurrection_game_list_problems($input, $values));
        self::assertSame([], resurrection_game_list_problems(['enabled' => ''] + $input, ['game_url' => null]), 'off needs no game address');
        self::assertSame(['description'], array_keys(resurrection_game_list_problems(['description' => ''] + $input, $values)));
        self::assertSame([], resurrection_game_list_problems(['description' => '', 'enabled' => ''] + $input, $values));
        self::assertSame(['description'], array_keys(resurrection_game_list_problems(['description' => str_repeat('a', 501)] + $input, $values)));
        self::assertSame(['address'], array_keys(resurrection_game_list_problems(['address' => 'http://games.dragonsys.org'] + $input, $values)));
        self::assertSame(['enabled'], array_keys(resurrection_game_list_problems($input, ['game_url' => null])));
        self::assertSame(['description', 'address', 'enabled'], array_keys(resurrection_game_list_problems(['description' => '', 'address' => 'x'] + $input, ['game_url' => null])));
    }

    public function testTheJoinAndLeaveLinksCarryTheGamesAddress(): void
    {
        self::assertSame('https://games.dragonsys.org/join?url=https%3A%2F%2Fgame.example.org',
            resurrection_game_list_link('https://games.dragonsys.org', 'join', 'https://game.example.org'));
        self::assertSame('https://list.example.net/leave?url=https%3A%2F%2Fexample.org%2Flotgd',
            resurrection_game_list_link('https://list.example.net', 'leave', 'https://example.org/lotgd'));
    }

    public function testNothingPersonalIsInTheListing(): void
    {
        $json = resurrection_game_list_json(self::listing(['gameadminemail' => 'secret@example.org', 'lastip' => '203.0.113.9']));
        foreach (['secret@example.org', '203.0.113.9', 'password', 'login', '@'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
        // Only the settings the listing reads are read from the table.
        foreach (['gameadminemail', 'impressum', 'webcron_secret_hash'] as $setting) {
            self::assertNotContains($setting, [...RESURRECTION_GAME_LIST_SETTINGS, ...RESURRECTION_GAME_LIST_READS]);
        }
    }

    public function testTheNamesFitTheColumnsThatHoldThem(): void
    {
        // settings.setting and game_texts.name are varchar(20): a longer name is refused by a strict database, and cut
        // (so the row is never found again) by a lenient one.
        foreach ([...RESURRECTION_GAME_LIST_SETTINGS, RESURRECTION_GAME_LIST_TEXT] as $name) {
            self::assertLessThanOrEqual(20, strlen($name), $name);
        }
        self::assertSame(['game_list_enabled', 'game_list_players', 'game_list_active', 'game_list_address', 'game_list_changed'], RESURRECTION_GAME_LIST_SETTINGS);
        self::assertLessThanOrEqual(20, strlen(RESURRECTION_GAME_LIST_RESULT));
    }

    /** @return array{0: object, 1: array<string, mixed>} a transport that records what it was asked and answers as told, and the values to send for */
    private static function fake(int $status, string $body, ?string $error = null): array
    {
        $transport = new class ($status, $body, $error) implements \Resurrection\GameList\ListTransport {
            /** @var list<array{url: string, fields: array<string, string>, agent: string, seconds: int}> */
            public array $calls = [];
            public function __construct(private int $status, private string $body, private ?string $error) {}
            public function post(string $url, array $fields, string $userAgent, int $seconds): array
            {
                $this->calls[] = ['url' => $url, 'fields' => $fields, 'agent' => $userAgent, 'seconds' => $seconds];
                return ['status' => $this->status, 'body' => $this->body, 'error' => $this->error];
            }
        };
        return [$transport, ['game_url' => 'https://game.example.org', 'address' => 'https://games.dragonsys.org']];
    }

    public function testTheGameRegistersAndUnregistersWithOnePostAndNothingElse(): void
    {
        [$transport, $values] = self::fake(201, '{"ok":true,"status":"added","name":"Ashen"}');
        $result = resurrection_game_list_attempt('register', $values, 1798000000, $transport);
        self::assertCount(1, $transport->calls);
        // One form field, the game's own address; the list's own address and the action make the URL; ten seconds; a clear agent.
        self::assertSame(['url' => 'https://games.dragonsys.org/register', 'fields' => ['url' => 'https://game.example.org'],
            'agent' => 'LoGD-Resurrection-Enhanced/' . \Resurrection\Version::CURRENT . ' (+https://game.example.org)', 'seconds' => 10], $transport->calls[0]);
        self::assertSame(['time' => '2026-12-23 04:26:40', 'action' => 'register', 'ok' => true, 'http' => 201, 'status' => 'added', 'message' => ''], $result);
        [$transport, $values] = self::fake(200, '{"ok":true,"status":"removed"}');
        $result = resurrection_game_list_attempt('unregister', $values, 1798000000, $transport);
        self::assertSame('https://games.dragonsys.org/unregister', $transport->calls[0]['url']);
        self::assertSame([true, 'removed'], [$result['ok'], $result['status']]);
        // A list on this computer for a test list: the address is the one on the page.
        [$transport] = self::fake(200, '{"ok":true,"status":"updated"}');
        resurrection_game_list_attempt('register', ['address' => 'http://127.0.0.1:8080', 'game_url' => 'https://example.org/lotgd'], 1, $transport);
        self::assertSame(['http://127.0.0.1:8080/register', ['url' => 'https://example.org/lotgd']], [$transport->calls[0]['url'], $transport->calls[0]['fields']]);
    }

    public function testNothingIsSentWithoutAPublicAddressAndSaysWhy(): void
    {
        [$transport, $values] = self::fake(200, '{"ok":true}');
        foreach (['register', 'unregister'] as $action) {
            $result = resurrection_game_list_attempt($action, ['game_url' => null] + $values, 1798000000, $transport);
            self::assertSame([false, 'not-sent', 0], [$result['ok'], $result['status'], $result['http']], $action);
            self::assertStringContainsString('not a valid https:// address with no port', $result['message']);
            self::assertStringStartsWith('Nothing was sent: ', resurrection_game_list_result_line($result, 'https://games.dragonsys.org'));
        }
        self::assertSame([], $transport->calls, 'no request at all');
    }

    public function testWhatTheListSaysIsClassifiedAndShownAsPlainText(): void
    {
        $classify = static function (int $status, string $body, ?string $error = null, string $action = 'register'): array {
            [$transport, $values] = self::fake($status, $body, $error);
            return resurrection_game_list_attempt($action, $values, 1798000000, $transport);
        };
        $line = static fn (array $result): string => resurrection_game_list_result_line($result, 'https://games.dragonsys.org');
        self::assertSame('Listed on games.dragonsys.org (added 2026-12-23 04:26 UTC).', $line($classify(201, '{"ok":true,"status":"added"}')));
        self::assertSame('Listed on games.dragonsys.org (updated 2026-12-23 04:26 UTC).', $line($classify(200, '{"ok":true,"status":"updated"}')));
        self::assertSame('updated', $classify(200, '{"ok":true}')['status'], 'a list that names no status: 200 is an update');
        self::assertSame('Taken off games.dragonsys.org (2026-12-23 04:26 UTC).', $line($classify(200, '{"ok":true,"status":"removed"}', null, 'unregister')));
        self::assertSame('Taken off games.dragonsys.org (2026-12-23 04:26 UTC).', $line($classify(200, '{"ok":true,"status":"not-listed"}', null, 'unregister')));
        self::assertStringContainsString('still on games.dragonsys.org', $line($classify(200, '{"ok":true,"status":"still-listed"}', null, 'unregister')));
        // The list says no: its reason, as it came, cut to one short line.
        $refused = $classify(404, '{"ok":false,"error":"The game\'s listing answers 404: the admin has not opted in."}');
        self::assertSame([false, 'refused', 404], [$refused['ok'], $refused['status'], $refused['http']]);
        self::assertSame('The list refused it: The game\'s listing answers 404: the admin has not opted in. (2026-12-23 04:26 UTC).', $line($refused));
        self::assertSame('refused', $classify(422, '{"ok":false,"error":"description: missing"}')['status']);
        self::assertSame('refused', $classify(429, '{"ok":false,"error":"Too many requests"}')['status']);
        self::assertSame('refused', $classify(503, '{"ok":false,"error":"The list is full"}')['status']);
        self::assertSame('the list answered HTTP 500 without a reason', $classify(500, 'not json')['message']);
        self::assertSame('refused', $classify(200, '{"ok":false,"error":"x"}')['status'], 'ok must be true to count');
        // Text from outside is cleaned: no control characters, no direction marks, at most 120 characters.
        $dirty = $classify(502, json_encode(['ok' => false, 'error' => "bad\x07\n<b>x</b>\u{202E}" . str_repeat('y', 300)], JSON_THROW_ON_ERROR));
        self::assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F]|\x{202E}/u', $dirty['message']);
        self::assertSame(120, mb_strlen($dirty['message'], 'UTF-8'));
        self::assertStringContainsString('<b>x</b>', $dirty['message'], 'kept as text: the page escapes it');
        // No answer, and a redirect that is never followed.
        $silent = $classify(0, '', 'Connection refused');
        self::assertSame([false, 'unreachable', 0, 'Connection refused'], [$silent['ok'], $silent['status'], $silent['http'], $silent['message']]);
        self::assertSame('Could not reach the list: Connection refused (2026-12-23 04:26 UTC).', $line($silent));
        $moved = $classify(302, '');
        self::assertSame('redirect', $moved['status']);
        self::assertStringContainsString('redirect', $line($moved));
        // A failed unregister is no problem: the list takes the game off itself.
        self::assertStringContainsString('drops the game itself at its next check', $line($classify(502, '{"ok":false,"error":"x"}', null, 'unregister')));
        self::assertStringNotContainsString('drops the game itself', $line($silent));
        // A transport that throws is a failed request, not a failed save.
        $throws = new class implements \Resurrection\GameList\ListTransport {
            public function post(string $url, array $fields, string $userAgent, int $seconds): array { throw new \RuntimeException('secret detail'); }
        };
        $log = (string)ini_get('error_log');
        ini_set('error_log', sys_get_temp_dir() . '/game-list-test-' . getmypid() . '.log');
        try {
            $result = resurrection_game_list_attempt('register', ['game_url' => 'https://game.example.org', 'address' => 'https://games.dragonsys.org'], 1798000000, $throws);
        } finally {
            @unlink((string)ini_get('error_log'));
            ini_set('error_log', $log);
        }
        self::assertSame([false, 'unreachable'], [$result['ok'], $result['status']]);
        self::assertStringNotContainsString('secret', $result['message']);
    }

    public function testTheLastResultFitsItsRowAndIsReadBack(): void
    {
        $result = ['time' => '2026-12-23 04:26:40', 'action' => 'register', 'ok' => false, 'http' => 422, 'status' => 'refused', 'message' => str_repeat('é', 120)];
        $stored = resurrection_game_list_result_json($result);
        self::assertLessThanOrEqual(250, strlen($stored));
        $back = resurrection_game_list_result_parse($stored);
        self::assertNotNull($back);
        self::assertSame(['2026-12-23 04:26:40', 'register', false, 422, 'refused'], [$back['time'], $back['action'], $back['ok'], $back['http'], $back['status']]);
        self::assertStringStartsWith('éé', $back['message']);
        $short = array_replace($result, ['message' => 'plain']);
        self::assertSame($short, resurrection_game_list_result_parse(resurrection_game_list_result_json($short)));
        foreach (['', 'x', '[]', '{"time":"x"}', '{"time":"2026-12-23 04:26:40","action":"drop","ok":true,"http":200,"status":"","message":""}'] as $bad) {
            self::assertNull(resurrection_game_list_result_parse($bad), $bad);
        }
        self::assertSame('No request has been sent to the list yet.', resurrection_game_list_result_line(null, 'https://games.dragonsys.org'));
    }

    public function testTheTransportCallsOnlyHttpsOrAListOnThisComputer(): void
    {
        foreach (['https://games.dragonsys.org/register', 'http://127.0.0.1:8080/register', 'http://localhost/register', 'http://[::1]:9/register'] as $good) {
            self::assertTrue(\Resurrection\GameList\HttpListTransport::allowed($good), $good);
        }
        foreach (['http://games.dragonsys.org/register', 'http://127.0.0.1.evil.org/register', 'http://localhost.evil.org/', 'ftp://games.dragonsys.org/x',
                  'file:///etc/passwd', 'https://user:pass@games.dragonsys.org/register', '//games.dragonsys.org/register', 'games.dragonsys.org'] as $bad) {
            self::assertFalse(\Resurrection\GameList\HttpListTransport::allowed($bad), $bad);
        }
        foreach ([true, false] as $curl) {
            $answer = (new \Resurrection\GameList\HttpListTransport($curl))->post('http://games.dragonsys.org/register', ['url' => 'https://game.example.org'], 'test', 1);
            self::assertSame(0, $answer['status']);
            self::assertStringContainsString('https://', (string)$answer['error']);
        }
    }

    public function testOnlyTheTransportOpensAConnectionAndItFollowsNothing(): void
    {
        // The list reads the game; the game's only outgoing requests are the two POSTs to the list's address. The one file
        // that can open a connection is the transport; nothing else of this feature can, and the game's own address, never
        // the request's, is the one it sends.
        $root = dirname(__DIR__, 2);
        foreach (['lib/game_list.php', 'game_listing.php', 'upgrades/0023-game-list.php', 'src/GameList/ListTransport.php'] as $file) {
            $source = (string)file_get_contents($root . '/' . $file);
            self::assertDoesNotMatchRegularExpression('/\b(curl_\w+|fsockopen|pfsockopen|stream_socket_client|stream_context_create|fopen\s*\(\s*[\'"]https?:|file_get_contents|\bmail\(|gethostbyname|dns_get_record|socket_connect)/i', $source, $file);
            self::assertStringNotContainsString('HTTP_HOST', $source, $file);
            self::assertStringNotContainsString('SERVER_NAME', $source, $file);
            self::assertStringNotContainsString('REQUEST_URI', $source, $file);
            self::assertStringNotContainsString('session_start', $source, $file);
            self::assertStringNotContainsString('setcookie', $source, $file);
        }
        foreach (['game_listing.php'] as $file) {
            $code = preg_replace('#//.*$#m', '', (string)file_get_contents($root . '/' . $file)) ?? '';
            self::assertStringNotContainsString('lib/common.php', $code, $file . ' starts no session');
            self::assertStringNotContainsString('game_list_notify', $code, $file . ' sends nothing');
        }
        $transport = (string)file_get_contents($root . '/src/GameList/HttpListTransport.php');
        self::assertStringContainsString('CURLOPT_FOLLOWLOCATION => false', $transport);
        self::assertStringContainsString("'follow_location' => 0", $transport);
        self::assertStringContainsString('CURLOPT_SSL_VERIFYPEER => true', $transport);
        self::assertStringNotContainsString('FOLLOWLOCATION => true', $transport);
        self::assertSame(2, preg_match_all('/(?<!function )resurrection_game_list_notify\(/', (string)file_get_contents($root . '/lib/game_list.php')), 'the save and the Register again button');
        // LoGDnet stays disabled: this feature adds no setting or file that enables it.
        $code = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', (string)file_get_contents($root . '/lib/game_list.php')) ?? '';
        self::assertStringNotContainsString('logdnet', strtolower($code));
    }

    public function testTheSampleServerRulesSendOnlyTheListingToTheGameAndBeforeTheDotPaths(): void
    {
        $root = dirname(__DIR__, 2) . '/docs/hosting/';
        $htaccess = (string)file_get_contents($root . 'htaccess');
        $rule = 'RewriteRule "^\.well-known/game-listing\.json$" game_listing.php [L]';
        self::assertSame(1, substr_count($htaccess, $rule));
        $dots = strpos($htaccess, 'RewriteRule "(^|/)\.(?!well-known');
        self::assertNotFalse($dots);
        self::assertLessThan($dots, (int)strpos($htaccess, $rule), 'the listing rule comes before the rule that refuses dot paths');
        self::assertGreaterThan((int)strpos($htaccess, 'RewriteEngine On'), (int)strpos($htaccess, $rule));
        $nginx = (string)file_get_contents($root . 'nginx.conf');
        $location = 'location = /.well-known/game-listing.json { rewrite ^ /game_listing.php last; }';
        self::assertSame(1, substr_count($nginx, $location));
        self::assertLessThan((int)strpos($nginx, 'location ~ /\.(?!well-known/)'), (int)strpos($nginx, $location));
        $apache = (string)file_get_contents($root . 'apache.conf');
        self::assertSame(1, substr_count($apache, 'RewriteRule "^/\.well-known/game-listing\.json$" "/game_listing.php" [PT,L]'));
        // Never the whole folder: certificate renewals must keep working, and no real file is at the address.
        foreach ([$htaccess, $nginx, $apache] as $file) {
            self::assertSame(0, preg_match('#well-known/?\)?\$?\s+["\']?[a-z_/]*\.php#', $file), 'no rule sends all of .well-known/ to PHP');
        }
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/.well-known/game-listing.json');
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/.well-known');
    }
}
