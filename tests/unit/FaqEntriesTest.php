<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The questions a module adds to the F.A.Q. (maintenance task 121, issue #176; docs/MAINT121-20261220.md): what the game
 * keeps of a module's answer to the hook `faq-entries`, the groups and their order, how an entry is shown, what the
 * bundled villages and contracts modules give, and the Game Settings switch. The page itself, with fixture modules in a
 * real game, is tests/tooling/test_faq_entries_http.py. No database is needed here.
 */
final class FaqEntriesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'all_tables', 'game_settings',
                  'faq_entries'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        require_once 'lib/installer/bundled_modules.php';
        require_once 'modules/villages/faq.php';
        require_once 'modules/contracts/misc_functions.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        $GLOBALS['settings'] = ['enabletranslation' => '0', 'charset' => 'UTF-8', 'faqmodules' => '1', 'daysperday' => '4',
            'serverlanguages' => 'en,English'];
        $GLOBALS['nestedtags'] = [];
        $GLOBALS['output'] = '';
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
    }

    /** @return array<string, mixed> */
    private static function good(array $over = []): array
    {
        return $over + ['title' => 'A question?', 'text' => 'An answer.'];
    }

    public function testTheGroupsAreTheGamesAndAnUnknownOneIsModules(): void
    {
        self::assertSame(['gameplay' => 'Game play', 'places' => 'Places', 'money' => 'Money and items', 'modules' => 'Modules'],
            resurrection_faq_groups());
        foreach (['Game play' => 'gameplay', 'game play' => 'gameplay', '  GAME  PLAY ' => 'gameplay', 'game-play' => 'gameplay',
                  'game_play' => 'gameplay', 'gameplay' => 'gameplay', 'Places' => 'places', 'PLACES' => 'places',
                  'Money and items' => 'money', 'money' => 'money', 'Modules' => 'modules', 'Secret Lair' => 'modules',
                  '' => 'modules', 'Places and more' => 'modules'] as $given => $key) {
            self::assertSame($key, resurrection_faq_group_key($given), var_export($given, true));
        }
        foreach ([null, 7, 1.5, true, [], ['Places'], new \stdClass()] as $given) {
            self::assertSame('modules', resurrection_faq_group_key($given), get_debug_type($given));
        }
    }

    public function testATitleIsOneLinePlainTextAndATextKeepsOnlyTheCodesThatDoNotLayOutThePage(): void
    {
        // A title: no code, one line, trimmed.
        self::assertSame('Where is it?', resurrection_faq_clean_text("  `4Where`0   is\n\tit?  ", 120, true));
        self::assertSame('Plain', resurrection_faq_clean_text('Plain`', 120, true), 'a lone backtick at the end begins no code');
        // A text: colors, `n, `b and `i stay; the codes that lay out the page go; "``" stays.
        self::assertSame('`4red`0 `bbold`b `iit`i`nnext ``', resurrection_faq_clean_text('`4red`0 `bbold`b `iit`i`nnext ``', 2000, false));
        self::assertSame('ABCDEFG', resurrection_faq_clean_text('`cA`c`HB`H`<C`<`>D`>`wE`w`hF`hG', 2000, false), 'center, highlight, floats, weapon and emphasis codes are removed');
        // Control characters go, new lines stay in a text.
        self::assertSame("one\ntwo", resurrection_faq_clean_text("one\x00\x07\ntwo\x7f", 2000, false));
        // Only text is accepted, as UTF-8, and not empty.
        foreach ([null, 5, 1.5, true, [], ['x'], new \stdClass(), '', "  \n\t ", '`4`0', "bad \xff bytes", "\xc3"] as $given) {
            self::assertNull(resurrection_faq_clean_text($given, 2000, false), var_export($given, true));
        }
        self::assertSame('Müller’s “quote” 日本語', resurrection_faq_clean_text('Müller’s “quote” 日本語', 120, true));
    }

    public function testALongTextIsCutByCharactersNotBytes(): void
    {
        self::assertSame(str_repeat('x', 120), resurrection_faq_clean_text(str_repeat('x', 500), 120, true));
        self::assertSame(str_repeat('é', 120), resurrection_faq_clean_text(str_repeat('é', 500), 120, true), 'two-byte letters count once');
        self::assertSame(str_repeat('日', 2000), resurrection_faq_clean_text(str_repeat('日', 2001), 2000, false));
        self::assertSame(str_repeat('y', 2000), resurrection_faq_clean_text(str_repeat('y', 2000), 2000, false));
        self::assertSame(str_repeat('a', 119), resurrection_faq_clean_text(str_repeat('a', 119) . ' b', 120, true), 'a cut leaves no trailing space');
    }

    public function testAnEntryKeepsItsFourPartsAndNothingElse(): void
    {
        $entries = resurrection_faq_clean_entries(['entries' => [
            ['title' => ' Q1 ', 'text' => 'A1', 'section' => 'places', 'order' => 5, 'module' => 'villages', 'code' => 'phpinfo();', 'html' => '<b>'],
        ]]);
        self::assertSame([['title' => 'Q1', 'text' => 'A1', 'group' => 'places', 'order' => 5]], $entries);
    }

    public function testWhatIsNotWellFormedIsDroppedWithoutAnError(): void
    {
        $bad = ['text', 7, null, true, 1.5, [], ['title' => 'No text'], ['text' => 'No title'], ['title' => '', 'text' => 'x'],
            ['title' => 'x', 'text' => ''], ['title' => 123, 'text' => 'x'], ['title' => 'x', 'text' => 123],
            ['title' => ['a'], 'text' => 'x'], ['title' => 'x', 'text' => ['a']], ['title' => null, 'text' => null],
            ['title' => "bad \xff", 'text' => 'x'], ['title' => 'x', 'text' => "bad \xff"], ['title' => '  ', 'text' => 'x'],
            ['title' => 'x', 'text' => new \stdClass()]];
        self::assertSame([], resurrection_faq_clean_entries(['entries' => $bad]));
        // The good ones among them are kept, in their order.
        $kept = resurrection_faq_clean_entries(['entries' => [...$bad, self::good(['title' => 'One']), 'junk', self::good(['title' => 'Two'])]]);
        self::assertSame(['One', 'Two'], array_column($kept, 'title'));
        // An answer that is not the expected shape gives nothing.
        foreach ([null, false, 'entries', 5, [], ['entries' => null], ['entries' => 'x'], ['entries' => 5], ['entries' => new \stdClass()],
                  ['other' => [self::good()]]] as $answer) {
            self::assertSame([], resurrection_faq_clean_entries($answer), var_export($answer, true));
        }
    }

    public function testTheSectionAndTheOrderAreOptionalAndForgiving(): void
    {
        $answer = static fn (array $entry): array => resurrection_faq_clean_entries(['entries' => [self::good() + $entry]])[0];
        self::assertSame(['modules', 0], [$answer([])['group'], $answer([])['order']], 'both missing');
        self::assertSame('modules', $answer(['section' => 'Secret'])['group']);
        self::assertSame('modules', $answer(['section' => ['Places']])['group']);
        foreach ([[5, 5], ['7', 7], ['-3', -3], [0, 0], [-2000, -1000], [2000, 1000], ['999999', 1000], ['-999999', -1000],
                  ['3.5', 0], ['x', 0], ['', 0], [' 4', 0], ['1e3', 0], ['1234567', 0], ['+5', 0], ["5\n", 0]] as [$given, $expected]) {
            self::assertSame($expected, $answer(['order' => $given])['order'], var_export($given, true));
        }
        foreach ([null, 2.5, true, [], [1]] as $given) {
            self::assertSame(0, $answer(['order' => $given])['order'], get_debug_type($given));
        }
    }

    public function testAModuleIsReadForAtMost25Entries(): void
    {
        $many = [];
        for ($i = 1; $i <= 40; $i++) $many[] = self::good(['title' => 'Q' . $i]);
        $kept = resurrection_faq_clean_entries(['entries' => $many]);
        self::assertCount(25, $kept);
        self::assertSame('Q25', $kept[24]['title']);
        // The 25 count the entries looked at, so a module cannot make the game read a long list of junk.
        $junk = array_fill(0, 30, 'junk');
        $junk[] = self::good(['title' => 'Late']);
        self::assertSame([], resurrection_faq_clean_entries(['entries' => $junk]));
        self::assertSame(25, RESURRECTION_FAQ_MODULE_ENTRIES);
        self::assertSame(100, RESURRECTION_FAQ_TOTAL_ENTRIES);
    }

    /**
     * Maintenance task 125 (issue #189): a module's answer may also say `'page' => true` (exactly true), which gives it a page
     * of its own; anything else leaves it on the shared page.
     */
    public function testAModuleAsksForAPageOfItsOwnWithTrueAndNothingElse(): void
    {
        self::assertTrue(resurrection_faq_wants_page(['entries' => [], 'page' => true]));
        foreach ([false, 1, 0, '1', 'true', 'yes', [], [true], null, 1.0, new \stdClass()] as $given) {
            self::assertFalse(resurrection_faq_wants_page(['page' => $given]), var_export($given, true));
        }
        foreach ([[], ['entries' => []], null, 'page', true, 5] as $answer) {
            self::assertFalse(resurrection_faq_wants_page($answer), var_export($answer, true));
        }
        // A page title is plain text on one line, cut at 120 characters; none or an unusable one is "no title".
        self::assertSame('The Lantern Guide', resurrection_faq_page_title(['pagetitle' => "  `4The`0 \n Lantern\tGuide  "]));
        self::assertSame(str_repeat('a', 120), resurrection_faq_page_title(['pagetitle' => str_repeat('a', 500)]));
        foreach ([[], ['pagetitle' => ''], ['pagetitle' => '   '], ['pagetitle' => '`4`0'], ['pagetitle' => 5], ['pagetitle' => ['x']],
                  ['pagetitle' => null], ['pagetitle' => "bad \xff"], null, 'pagetitle', true] as $answer) {
            self::assertNull(resurrection_faq_page_title($answer), var_export($answer, true));
        }
        // A title is translated and cleaned again in the module's schema.
        self::assertSame('The Lantern Guide', resurrection_faq_page_title_text('lanterns', 'The Lantern Guide'));
    }

    public function testAModuleWithItsOwnPageIsReadFor50EntriesAndOneWithoutFor25(): void
    {
        $many = [];
        for ($i = 1; $i <= 80; $i++) $many[] = self::good(['title' => 'Q' . $i]);
        self::assertCount(25, resurrection_faq_clean_entries(['entries' => $many]));
        self::assertCount(25, resurrection_faq_clean_entries(['entries' => $many, 'page' => 1]), 'only true asks for a page');
        $page = resurrection_faq_clean_entries(['entries' => $many, 'page' => true]);
        self::assertCount(50, $page);
        self::assertSame('Q50', $page[49]['title']);
        self::assertCount(7, resurrection_faq_clean_entries(['entries' => $many, 'page' => true], 7));
        // The 50 count the entries looked at, as the 25 do.
        $junk = array_fill(0, 60, 'junk');
        $junk[] = self::good(['title' => 'Late']);
        self::assertSame([], resurrection_faq_clean_entries(['entries' => $junk, 'page' => true]));
        self::assertSame(50, RESURRECTION_FAQ_PAGE_ENTRIES);
        self::assertSame(25, RESURRECTION_FAQ_MODULE_ENTRIES);
        self::assertSame(100, RESURRECTION_FAQ_TOTAL_ENTRIES, 'the shared page stays at 100 whatever the pages of its own have');
        self::assertSame(120, RESURRECTION_FAQ_PAGE_TITLE_LENGTH);
    }

    public function testTheAddressOfAPageOfItsOwnTakesOnlyLettersDigitsAndUnderscores(): void
    {
        foreach (['villages', 'faq_entries_c', 'Mod9', '0', str_repeat('a', 50)] as $name) {
            self::assertTrue(resurrection_faq_valid_module_name($name), $name);
        }
        foreach (['', ' ', 'a b', 'a-b', 'a.b', 'a/b', '../x', "a\n", "a\0", 'a%20b', '<b>', "a'b", 'é', str_repeat('a', 51), null, 5, ['a'], true, 1.5] as $name) {
            self::assertFalse(resurrection_faq_valid_module_name($name), var_export($name, true));
        }
    }

    public function testTheTableOfContentsLinksEachQuestionToTheAnchorBeforeIt(): void
    {
        self::assertSame('faq-places-2', resurrection_faq_anchor('places', 2));
        self::assertSame('', resurrection_faq_toc_html([]));
        $entry = static fn (string $title): array => ['title' => $title, 'text' => 't', 'group' => 'x', 'order' => 0, 'module' => 'mymodule'];
        $html = resurrection_faq_toc_html([
            'gameplay' => [$entry('<b>Hi</b> & "you"?')],
            'places' => [$entry('First?'), $entry('Second?')],
            'nosuchgroup' => [$entry('Odd?')],
        ]);
        self::assertStringStartsWith('<div class="faq-toc"><b>Questions on this page</b>', $html);
        self::assertStringEndsWith('</div>', $html);
        preg_match_all('/<a href="#([a-z0-9-]+)">([^<]*)<\/a>/', $html, $links, PREG_SET_ORDER);
        self::assertSame(['faq-gameplay-1', 'faq-places-1', 'faq-places-2', 'faq-nosuchgroup-1'], array_column($links, 1));
        self::assertSame(['1. &lt;b&gt;Hi&lt;/b&gt; &amp; &quot;you&quot;?', '1. First?', '2. Second?', '1. Odd?'], array_column($links, 2));
        // The groups' headings, in the order given; an unknown group is Modules.
        self::assertSame(['Game play', 'Places', 'Modules'], array_map(static fn (array $m): string => $m[1],
            (static function (string $html): array { preg_match_all('/<i>([^<]*)<\/i>/', $html, $m, PREG_SET_ORDER); return $m; })($html)));
        foreach (['<b>Hi</b>', '<script', 'onerror'] as $raw) self::assertStringNotContainsString($raw, $html);
        // Maintenance task 126 (issue #192, my decision on the test site): no table of contents, on the shared page or a
        // module's own page (both are made here), has a bullet before its numbered links.
        foreach (['&#149;', "\u{2022}", "\x95"] as $bullet) self::assertStringNotContainsString($bullet, $html);
        self::assertStringContainsString('<br><a href="#faq-places-2">2. Second?</a><br>', $html);
    }


    public function testEntriesAreSortedByGroupThenOrderThenAsked(): void
    {
        $entry = static fn (string $title, string $group, int $order, string $module = 'm'): array =>
            ['title' => $title, 'text' => 't', 'group' => $group, 'order' => $order, 'module' => $module];
        $sorted = resurrection_faq_sort([
            $entry('mod-b', 'modules', 0), $entry('money-1', 'money', 1), $entry('places-20', 'places', 20), $entry('play-5', 'gameplay', 5),
            $entry('places-10-first', 'places', 10, 'a'), $entry('places-10-second', 'places', 10, 'b'), $entry('places-neg', 'places', -5),
            $entry('play-0', 'gameplay', 0), $entry('mod-a', 'modules', -1),
        ]);
        self::assertSame(['play-0', 'play-5', 'places-neg', 'places-10-first', 'places-10-second', 'places-20', 'money-1', 'mod-a', 'mod-b'],
            array_column($sorted, 'title'));
        self::assertArrayNotHasKey('position', $sorted[0]);
        self::assertSame([], resurrection_faq_sort([]));
    }

    public function testAnEntryIsShownEscapedInTheFaqColorsAndClosed(): void
    {
        $html = resurrection_faq_entry_html(3, ['module' => 'mymodule', 'title' => '<b>Hi</b> & "you"',
            'text' => "<script>alert(1)</script><?php echo 1; ?> `4red`nline`b bold"]);
        self::assertStringStartsWith("<span class='colLtYellow'>3. &lt;b&gt;Hi&lt;/b&gt; &amp; &quot;you&quot;", $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&lt;?php echo 1; ?&gt;', $html);
        self::assertStringContainsString("<span class='colDkRed'>red<br>", $html);
        foreach (['<script', '<?php', '<b>Hi'] as $raw) self::assertStringNotContainsString($raw, $html);
        // What the text opened is closed inside it.
        self::assertSame(substr_count($html, '<span'), substr_count($html, '</span>'));
        self::assertSame(substr_count($html, '<b>'), substr_count($html, '</b>'));
        self::assertSame([], array_filter($GLOBALS['nestedtags'], static fn ($open): bool => (bool)$open), 'the page keeps no color open');
    }

    public function testTheBundledModulesGiveWellFormedEntriesInTheGamesGroups(): void
    {
        foreach (['villages' => villages_faq_entries(), 'contracts' => contracts_faq_entries()] as $module => $entries) {
            self::assertNotEmpty($entries, $module);
            $kept = resurrection_faq_clean_entries(['entries' => $entries]);
            self::assertCount(count($entries), $kept, $module . ': none is dropped');
            foreach ($kept as $i => $entry) {
                self::assertNotSame('modules', $entry['group'], $module . ' puts its questions in a group of the game');
                self::assertSame($entries[$i]['title'], $entry['title'], 'the title is kept as written');
                self::assertSame($entries[$i]['text'], $entry['text'], 'the text is kept as written');
                self::assertStringEndsWith('?', $entry['title']);
                self::assertLessThanOrEqual(400, mb_strlen($entry['text']), 'short');
            }
            $orders = array_map(static fn (array $e): string => $e['group'] . $e['order'], $kept);
            self::assertSame($orders, array_values(array_unique($orders)), $module . ' orders its questions');
        }
        self::assertSame(['places'], array_values(array_unique(array_column(resurrection_faq_clean_entries(['entries' => villages_faq_entries()]), 'group'))));
        self::assertSame(['gameplay', 'money'], array_column(resurrection_faq_clean_entries(['entries' => contracts_faq_entries()]), 'group'));
    }

    public function testTheSwitchOffGivesNothingWithoutAskingAnyModule(): void
    {
        $GLOBALS['settings']['faqmodules'] = '0';
        self::assertFalse(resurrection_faq_modules_shown());
        self::assertSame([], resurrection_faq_entries(), 'no module is asked: the hook is not even looked up');
        $GLOBALS['settings']['faqmodules'] = '1';
        self::assertTrue(resurrection_faq_modules_shown());
    }

    public function testTheSwitchIsAGameSettingInHomePageAndNamesDefaultingToOn(): void
    {
        // The layout asks whether account mail is on, which reads the database when an earlier test left a connection open.
        $connection = $GLOBALS['dbinfo']['connection'] ?? null;
        unset($GLOBALS['dbinfo']['connection']);
        try {
            $layout = resurrection_core_layout();
        } finally {
            if ($connection !== null) $GLOBALS['dbinfo']['connection'] = $connection;
        }
        self::assertSame('Show the questions modules add to the F.A.Q.,bool', $layout['faqmodules']);
        $keys = array_keys($layout);
        self::assertGreaterThan(array_search('newspapername', $keys, true), array_search('faqmodules', $keys, true), 'after the names');
        self::assertLessThan(array_search('daysperday', $keys, true), array_search('faqmodules', $keys, true), 'still in Home page and names');
        self::assertSame('1', resurrection_core_defaults()['faqmodules']);
        self::assertArrayHasKey('faqmodules', resurrection_game_settings_help());
        self::assertStringContainsString('Default: Yes.', resurrection_game_settings_help()['faqmodules']);
    }

    public function testTheFilesFitTogether(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        self::assertStringContainsString('case "faqmodules":', (string)file_get_contents($root . 'petition.php'));
        self::assertFileExists($root . 'lib/petition/petition_faqmodules.php');
        $faq = (string)file_get_contents($root . 'lib/petition/petition_faq.php');
        self::assertStringContainsString('petition.php?op=faqmodules', $faq);
        self::assertLessThan(strpos($faq, 'modulehook("faq-toc")'), strpos($faq, 'petition.php?op=faqmodules'), 'the link is before the modules\' own links');
        foreach (['modules/villages/install.php', 'modules/contracts/install.php'] as $install) {
            self::assertStringContainsString('module_addhook("faq-entries");', (string)file_get_contents($root . $install), $install);
        }
        // The modules' versions rose with the new hook, so an upgrade runs their install again (Villages again in task 123,
        // when its own help page and its faq-toc hook went; both again in tasks 125 and 126, which gave them pages of their own).
        self::assertSame('1.6.0', resurrection_bundled_module_versions()['villages'] ?? null);
        self::assertSame('1.2', resurrection_bundled_module_versions()['contracts'] ?? null);
    }

    /**
     * Maintenance task 123 (issue #185): Villages' help was a page of its own, linked from the contents by the `faq-toc` hook,
     * a link that never opened from the F.A.Q. Its five questions are answered by `villages_faq_entries()` now, together with
     * what the page's text left to the module's rules, and the page, its hook and its operation are gone.
     */
    public function testVillagesAnswersTheQuestionsOfItsOldHelpPageAndHasNoPageOrContentsHookOfItsOwn(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        $entries = villages_faq_entries();
        $titles = array_column($entries, 'title');
        // The old page's five questions.
        foreach (['Why do I have a home village?', 'How do I get to another village?', 'What does a journey cost?', 'What happens on the road?', 'What if the way is blocked?'] as $title) {
            self::assertContains($title, $titles);
        }
        $text = implode(' ', array_column($entries, 'text'));
        foreach (['only some roads out of it', 'Personal Info', 'half of a road', 'thirtieth', 'extra free journeys', 'truant', 'Shades', 'race village', 'no extra forest fight'] as $phrase) {
            self::assertStringContainsString($phrase, $text, $phrase);
        }
        self::assertCount(12, $entries);
        self::assertFalse(function_exists('villages_faq_page'), 'the page itself is gone');
        self::assertStringNotContainsString('faq-toc', (string)file_get_contents($root . 'modules/villages/install.php'));
        self::assertStringNotContainsString('faq-toc', (string)file_get_contents($root . 'modules/villages/dohook.php'));
        self::assertStringNotContainsString("'faq'", (string)file_get_contents($root . 'modules/villages/run.php'));
    }
}
