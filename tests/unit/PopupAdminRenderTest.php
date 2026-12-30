<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;
require_once __DIR__ . '/../support/test_tree.php';
require_once __DIR__ . '/../../src/Ui/AssetUrl.php';

/**
 * The popups (mail, petition, MoTD, the translator tool) and the admin and superuser screens on real pages (Phase 5
 * task 11, docs/PHASE5-TASK11-POPUPS-ADMIN-20261101.md).
 *
 * A staff account with every editor's flag reads its mail (unread, read and system mail), the MoTD with a poll, the
 * petition pages, and the Grotto and its editors. In the Resurrection template each page is checked for its new
 * components. Until Phase 5 task 15 every page was also rendered in a 1.1.2 skin (jade.htm, by its cookie) and compared
 * byte for byte with what 5dafec8 printed (tests/fixtures/popup-admin-old-skin.json); the skins are gone, and so are
 * that test and its fixture (docs/PHASE5-TASK15-REMOVE-SKINS-20261105.md).
 *
 * Rendering is the other render tests': the PHP CLI over a symlinked tree, one PHP session kept across the pages. The
 * pages list what the whole database holds (players, petitions, comments, modules), so the class always works on its own
 * install: an empty database is installed here with scripts/install.php --modules=none; an install another test left
 * (the full suite's order) is set aside first (each table's definition and rows saved to a file, then dropped, since the
 * installer refuses a database that is not empty) and put back, unchanged, after.
 * The game clock is pinned (tests/unit/GameClock.php).
 */
final class PopupAdminRenderTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string PASSWORD = 'Synthetic popup render player password';
    /** Every editor's flag, without the debug output, the source viewer, the SQL console, the payment log or the
     * translator's (which puts a translate link before every string); the translator tool's page adds that one. */
    private const int STAFF = 80206847 & ~262144;
    private const int TRANSLATOR = 262144;
    private const string COPYRIGHT = 'Game Design and Code: Copyright &copy; 2002-2005, Eric Stevens & JT Traub, &copy; 2006-2007, Dragonprime Development Team';
    private const string ATTRIBUTION = 'based on <a href="https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection" target="_blank" rel="noopener">Resurrection</a> by <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> and <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>';

    /** The popups, by label: their URL ({unread}, {read}, {system} and {pen} are the fixture's ids). */
    private const array POPUPS = [
        'mail inbox' => 'mail.php',
        'mail read' => 'mail.php?op=read&id={unread}',
        'mail read system' => 'mail.php?op=read&id={system}',
        'mail address' => 'mail.php?op=address',
        'mail write' => 'mail.php?op=write&to=RzPen',
        'mail reply' => 'mail.php?op=write&replyto={read}',
        'petition' => 'petition.php',
        'petition faq' => 'petition.php?op=faq',
        'petition faq1' => 'petition.php?op=faq1',
        'petition faq2' => 'petition.php?op=faq2',
        'petition faq3' => 'petition.php?op=faq3',
        'petition primer' => 'petition.php?op=primer',
        'motd' => 'motd.php',
        'motd add' => 'motd.php?op=add',
        'motd add poll' => 'motd.php?op=addpoll',
        'translator' => 'staff/translatortool.php?u=village&t=The+village+square+hustles+and+bustles.',
    ];

    /** The Grotto and the editors. */
    private const array ADMIN = [
        'grotto' => 'staff/superuser.php',
        'configuration' => 'staff/configuration.php',
        'creatures' => 'staff/creatures.php',
        'creature edit' => 'staff/creatures.php?op=edit&creatureid={creature}',
        'creature add' => 'staff/creatures.php?op=add',
        'users' => 'staff/user.php',
        'user edit' => 'staff/user.php?op=edit&userid={pen}',
        'user ban' => 'staff/user.php?op=setupban&userid={pen}',
        'mounts' => 'staff/mounts.php',
        'mount add' => 'staff/mounts.php?op=add',
        'companions' => 'staff/companions.php',
        'companion add' => 'staff/companions.php?op=add',
        'weapons' => 'staff/weaponeditor.php?level=0',
        'armor' => 'staff/armoreditor.php?level=0',
        'titles' => 'staff/titleedit.php',
        'modules' => 'staff/modules.php',
        'petitions' => 'staff/viewpetition.php',
        'petition view' => 'staff/viewpetition.php?op=view&id={petition}',
        'moderate' => 'staff/moderate.php',
        'bios' => 'staff/bios.php',
        'donators' => 'staff/donators.php',
        'referers' => 'staff/referers.php',
        'gamelog' => 'staff/gamelog.php',
        'untranslated' => 'staff/untranslated.php',
        'badwords' => 'staff/badword.php',
        'masters' => 'staff/masters.php',
        'master edit' => 'staff/masters.php?op=edit&id=1',
        'taunts' => 'staff/taunt.php',
        'taunt edit' => 'staff/taunt.php?op=edit&tauntid=1',
    ];

    private static string $tree = '';
    private static string $work = '';
    /** The file holding another test's install while this class runs ('' when none is set aside). */
    private static string $aside = '';
    /** Whether the database holds this class's install (or its start), to drop afterwards. */
    private static bool $owned = false;
    /** @var array<string, string> the fixture's ids */
    private static array $ids = [];
    /** @var array<string, mixed> the staff session */
    private static array $staff = [];

    public static function setUpBeforeClass(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { return; }
        $root = (string)realpath(self::ROOT);
        self::$work = sys_get_temp_dir() . '/resurrection-popup-render-' . bin2hex(random_bytes(6));
        self::$tree = self::$work . '/tree';
        mkdir(self::$tree . '/.sessions', 0700, true);
        foreach (scandir($root) ?: [] as $entry) {
            if (in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { continue; }
            resurrection_test_tree_entry($root, $entry, self::$tree);
        }
        file_put_contents(self::$tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
            'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
            'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
        chmod(self::$tree . '/dbconnect.php', 0600);
        $state = self::php('echo resurrection_install_state();');
        if ($state === 'installed') {
            self::setAside(self::$work . '/aside.json');
            $state = self::php('echo resurrection_install_state();');
        }
        try {
            if ($state !== 'empty') {
                throw new \RuntimeException('The disposable test database must be empty or installed, not ' . $state);
            }
            self::$owned = true;
            [$code, $out, $err] = self::process([PHP_BINARY, 'scripts/install.php', '--modules=none', self::$tree . '/dbconnect.php'], $root,
                ['RESURRECTION_ADMIN_LOGIN' => 'PopupRenderAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic popup render admin password'] + getenv());
            if ($code !== 0) { throw new \RuntimeException('Install failed: ' . $err . $out); }
            foreach (GameClock::settings() as $name => $value) { self::php('savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');'); }
            self::fixture();
        } catch (\Throwable $e) {
            self::restore();
            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tree === '') { return; }
        try {
            self::restore();
        } finally {
            self::remove(self::$work);
            self::$tree = '';
        }
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
    }

    /**
     * Every popup and admin page in the Resurrection template: the frame's head, the copyright line and the attribution
     * line once each, after it; no page-wide italics or bold left open (each tag the content opens, it closes).
     */
    public function testEveryPageRendersInTheResurrectionFrame(): void
    {
        foreach (self::POPUPS + self::ADMIN as $label => $url) {
            $page = $this->page($url);
            self::assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"en\">", $page, $label);
            self::assertStringContainsString('<link rel="stylesheet" href="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/resurrection.css') . '">', $page, $label);
            self::assertSame(1, substr_count($page, self::COPYRIGHT), $label);
            self::assertSame(1, substr_count($page, self::ATTRIBUTION), $label);
            self::assertGreaterThan(strpos($page, self::COPYRIGHT), strpos($page, self::ATTRIBUTION), $label);
            $document = $this->document($page);
            self::assertNotNull($document->querySelector('.rz-footer-credits'), $label);
            self::assertNull($document->querySelector('i .rz-footer-credits, b .rz-footer-credits, em .rz-footer-credits'), $label . ': the footer is not inside an open tag');
        }
    }

    /**
     * The mail popup: the Inbox and Write tabs; the inbox as a list, unread first, each unread letter with a New badge,
     * its subject the link, the sender and date after; Check All and Delete Checked secondary; the note plain; no italics
     * anywhere in the page (1.1.2's note left `i open to the end of the page). The read view: subject, sender, date, body,
     * then Reply (the one primary action, on a player's letter), Delete, Mark Unread, and Previous and Next.
     */
    public function testMailPopup(): void
    {
        $ids = self::$ids;
        $inbox = $this->document($this->page('mail.php'));
        $this->assertTabs($inbox, ['Inbox' => 'mail.php', 'Write' => 'mail.php?op=address'], 'Inbox');
        $letters = $inbox->querySelectorAll('.rz-content ul.rz-inbox > li.rz-mail');
        self::assertSame(3, $letters->length);
        $order = [];
        foreach ($letters as $letter) {
            $box = $letter->querySelector('input[type="checkbox"][name="msg[]"]');
            self::assertNotNull($box);
            $id = (string)$box->getAttribute('value');
            $order[] = $id;
            self::assertNotNull($box->closest('label'), "letter $id: the checkbox is labelled");
            self::assertStringContainsString('Select: ', (string)$box->closest('label')->textContent);
            $unread = $id !== $ids['read'];
            self::assertSame($unread, str_contains((string)$letter->getAttribute('class'), 'rz-mail-unread'), "letter $id");
            $badge = $letter->querySelector('.rz-badge.rz-badge-new');
            self::assertSame($unread, $badge !== null, "letter $id: a New badge only while unread");
            if ($badge !== null) { self::assertSame('New', trim((string)$badge->textContent)); }
            $subject = $letter->querySelector('a.rz-mail-subject');
            self::assertNotNull($subject);
            self::assertSame("mail.php?op=read&id=$id", $subject->getAttribute('href'));
            self::assertNotNull($letter->querySelector('.rz-mail-meta .rz-mail-from'));
            self::assertMatchesRegularExpression('/\A[A-Z][a-z]{2} \d\d, \d\d:\d\d [ap]m\z/', trim((string)$letter->querySelector('.rz-mail-meta .rz-mail-date')?->textContent));
        }
        self::assertSame([$ids['unread'], $ids['system'], $ids['read']], $order, 'unread first, then newest first');
        self::assertSame('Meet me at the inn', trim((string)$letters->item(0)?->querySelector('.rz-mail-subject')?->textContent));
        self::assertSame('System', trim((string)$letters->item(1)?->querySelector('.rz-mail-from')?->textContent));
        self::assertStringContainsString('RzPen', (string)$letters->item(2)?->querySelector('.rz-mail-from')?->textContent);
        $checkall = $inbox->querySelector('.rz-mail-actions button[data-rz-checkall="msg[]"]');
        self::assertNotNull($checkall);
        self::assertSame('Check All', trim((string)$checkall->textContent));
        self::assertSame('Delete Checked', $inbox->querySelector('.rz-mail-actions input[type="submit"]')?->getAttribute('value'));
        self::assertNull($inbox->querySelector('.rz-content .rz-button-primary'), 'the inbox has no primary action');
        // Maintenance task 66 (#30): with new mail, a plain button opens the oldest new message.
        $catchup = $inbox->querySelector('.rz-content p.rz-mail-catchup a.button.rz-mail-catchup-link');
        self::assertNotNull($catchup);
        self::assertSame('Read New Mail (2)', trim((string)$catchup->textContent));
        self::assertContains($catchup->getAttribute('href'), ["mail.php?op=read&id={$ids['unread']}", "mail.php?op=read&id={$ids['system']}"]);
        self::assertSame('mail.php?op=process', $inbox->querySelector('form.rz-inbox-form')?->getAttribute('action'));
        self::assertNotNull($inbox->querySelector('form.rz-inbox-form input[name="csrf_token"]'));
        self::assertNotNull($inbox->querySelector('script[src^="assets/ui/showform.js?v="]'));
        self::assertStringStartsWith('You currently have 3 messages in your inbox.', trim((string)$inbox->querySelector('.rz-content p.rz-mail-note')?->textContent));
        self::assertSame('Mail Box', trim((string)$inbox->querySelector('.rz-content h2.rz-mail-heading')?->textContent));
        $this->assertNoItalics($inbox, 'mail inbox');
        $html = $inbox->saveHtml();
        foreach (['newscroll.GIF', 'oldscroll.GIF', 'onClick', 'onclick'] as $gone) { self::assertStringNotContainsString($gone, $html, 'mail inbox'); }

        // A player's unread letter.
        $read = $this->document($this->page('mail.php?op=read&id={unread}'));
        $this->assertTabs($read, ['Inbox' => 'mail.php', 'Write' => 'mail.php?op=address'], 'Inbox');
        $message = $read->querySelector('.rz-content article.rz-mail-message');
        self::assertNotNull($message);
        self::assertSame('New Meet me at the inn', preg_replace('/\s+/', ' ', trim((string)$message->querySelector('h2.rz-mail-heading')?->textContent)));
        self::assertNotNull($message->querySelector('h2 .rz-badge.rz-badge-new'));
        self::assertStringContainsString('RzPen', (string)$message->querySelector('.rz-mail-meta .rz-mail-from')?->textContent);
        self::assertSame('2026-10-31 18:40:00', trim((string)$message->querySelector('.rz-mail-meta .rz-mail-date')?->textContent));
        $body = $message->querySelector('.rz-mail-body');
        self::assertNotNull($body);
        self::assertStringContainsString('The bard plays tonight.', (string)$body->textContent);
        self::assertStringContainsString('Save me a seat by the fire.', (string)$body->textContent);
        self::assertNotNull($body->querySelector('br'));
        $primary = $read->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length, 'Reply is the one primary action');
        self::assertSame('Reply', trim((string)$primary->item(0)?->textContent));
        self::assertSame('mail.php?op=write&replyto=' . $ids['unread'], $primary->item(0)?->getAttribute('href'));
        foreach (['del' => 'Delete', 'unread' => 'Mark Unread'] as $op => $label) {
            $form = $message->querySelector('form[action="mail.php?op=' . $op . '"]');
            self::assertNotNull($form, $label);
            self::assertSame($ids['unread'], $form->querySelector('input[name="id"]')?->getAttribute('value'));
            self::assertNotNull($form->querySelector('input[name="csrf_token"]'));
            self::assertSame($label, trim((string)$form->querySelector('button[type="submit"]')?->textContent));
        }
        $report = $message->querySelector('a[href^="petition.php?problem="]');
        self::assertNotNull($report);
        self::assertSame('Report to Admin', trim((string)$report->textContent));
        self::assertSame('mail.php?op=read&id=' . $ids['read'], $message->querySelector('nav.rz-pager a[href*="id=' . $ids['read'] . '"]')?->getAttribute('href'));
        self::assertNotNull($message->querySelector('nav.rz-pager a[href="mail.php?op=read&id=' . $ids['system'] . '"]'));
        $this->assertNoItalics($read, 'mail read');
        self::assertStringNotContainsString('scroll.GIF', $read->saveHtml());
        self::assertSame('1', self::php('echo db_query("SELECT seen FROM mail WHERE messageid=?", true, [' . (int)$ids['unread'] . '])[0]["seen"];'), 'reading marks the letter read');

        // The game's own letter: no Reply and no Report to Admin; the last letter's Next is off.
        $system = $this->document($this->page('mail.php?op=read&id={system}'));
        self::assertNull($system->querySelector('.rz-content .rz-button-primary'));
        self::assertNull($system->querySelector('.rz-content a[href^="mail.php?op=write"]'));
        self::assertNull($system->querySelector('.rz-content a[href^="petition.php"]'));
        self::assertSame('System', trim((string)$system->querySelector('.rz-mail-meta .rz-mail-from')?->textContent));
        self::assertSame('The clan has accepted you.', trim((string)$system->querySelector('.rz-mail-body')?->textContent));
        self::assertSame('true', $system->querySelector('nav.rz-pager span.rz-pager-off')?->getAttribute('aria-disabled'));
        $this->assertNoItalics($system, 'mail read system');

        // Writing: the Write tab, every field labelled, Send the one primary action.
        foreach (['mail address' => 'mail.php?op=address', 'mail write' => 'mail.php?op=write&to=RzPen', 'mail reply' => 'mail.php?op=write&replyto={read}'] as $label => $url) {
            $page = $this->document($this->page($url));
            $this->assertTabs($page, ['Inbox' => 'mail.php', 'Write' => 'mail.php?op=address'], 'Write');
            $this->assertLabelled($page, $label);
            $this->assertNoItalics($page, $label);
        }
        $write = $this->document($this->page('mail.php?op=write&to=RzPen'));
        $primary = $write->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length);
        self::assertSame('Send', trim((string)$primary->item(0)?->textContent));
        self::assertNotNull($write->querySelector('label[for="subject"]'));
        self::assertNotNull($write->querySelector('label[for="inputbody"]'));
    }

    /**
     * The petition (a labelled form, Submit the primary action), its FAQ pages, the MoTD (title, author and date, body;
     * the poll as a labelled form with Vote primary and bars, not rule.gif; reading it clears the unread mark as 1.1.2
     * did) and the translator tool (staff only, labelled, Save & Close primary).
     */
    public function testPetitionMotdAndTranslator(): void
    {
        $petition = $this->document($this->page('petition.php'));
        $this->assertLabelled($petition, 'petition');
        $primary = $petition->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length);
        self::assertSame('Submit', $primary->item(0)?->getAttribute('value'));
        self::assertSame('petition.php?op=submit', $primary->item(0)?->closest('form')?->getAttribute('action'));
        foreach (['petition faq' => 'petition.php?op=faq', 'petition faq1' => 'petition.php?op=faq1', 'petition faq2' => 'petition.php?op=faq2',
                  'petition faq3' => 'petition.php?op=faq3', 'petition primer' => 'petition.php?op=primer'] as $label => $url) {
            $page = $this->document($this->page($url));
            self::assertGreaterThan(200, strlen(trim((string)$page->querySelector('.rz-content')?->textContent)), $label);
            self::assertNull($page->querySelector('.rz-content .rz-button-primary'), $label);
        }

        $motd = $this->document($this->page('motd.php'));
        $items = [];
        foreach ($motd->querySelectorAll('.rz-content article.rz-motd') as $article) {
            $items[preg_replace('/\s+/', ' ', trim((string)$article->querySelector('h2.rz-motd-title')?->textContent))] = $article;
        }
        foreach (['Popup render fixture: the bridge is open' => ['2026-10-29 10:00:00', 'Travellers may pass at no charge.'],
                  'Popup render fixture: harvest fair' => ['2026-10-30 12:00:00', 'The harvest fair opens in the village square at noon.']] as $title => [$date, $text]) {
            self::assertArrayHasKey($title, $items);
            $article = $items[$title];
            self::assertSame($date, trim((string)$article->querySelector('.rz-motd-meta .rz-motd-date')?->textContent), $title);
            self::assertStringContainsString('RzStaff', (string)$article->querySelector('.rz-motd-meta .rz-motd-author')?->textContent, $title);
            self::assertStringContainsString($text, (string)$article->querySelector('.rz-motd-body')?->textContent, $title);
            self::assertNotNull($article->querySelector('.rz-motd-admin a.button[href^="motd.php?op=add&id="]'), $title);
            // Maintenance task 20: Delete asks on a page from the server (lib/motd.php), not in the browser.
            self::assertNotNull($article->querySelector('.rz-motd-admin form[action^="motd.php?op=del&id="] > button'), $title);
            self::assertNull($article->querySelector('[data-rz-confirm]'), $title);
        }
        self::assertNotNull($items['Popup render fixture: the bridge is open']->querySelector('.rz-motd-body br'), 'the body keeps its line breaks');
        self::assertArrayHasKey('Poll: Popup render fixture: the caravan', $items);
        $poll = $items['Poll: Popup render fixture: the caravan'];
        self::assertSame('Poll:', trim((string)$poll->querySelector('.rz-motd-kind')?->textContent));
        self::assertSame('2026-10-31 08:00:00', trim((string)$poll->querySelector('.rz-motd-date')?->textContent));
        self::assertSame('Which road should the caravan take?', trim((string)$poll->querySelector('fieldset.rz-poll > legend.rz-poll-question')?->textContent));
        $options = $poll->querySelectorAll('fieldset.rz-poll .rz-poll-option');
        self::assertSame(2, $options->length);
        foreach ([['The river road (0 - 0%)', '1'], ['The mountain pass (1 - 100%)', '400']] as $n => [$text, $bar]) {
            $option = $options->item($n);
            self::assertNotNull($option);
            $radio = $option->querySelector('input[type="radio"][name="choice"]');
            self::assertSame((string)$n, $radio?->getAttribute('value'));
            self::assertNotNull($motd->querySelector('label[for="' . $radio?->getAttribute('id') . '"]'), $text);
            self::assertSame($text, trim((string)$option->querySelector('.rz-poll-text')?->textContent));
            self::assertSame($bar, $option->querySelector('progress.rz-poll-bar')?->getAttribute('value'));
        }
        $vote = $poll->querySelectorAll('.rz-button-primary');
        self::assertSame(1, $vote->length);
        self::assertSame('Vote', $vote->item(0)?->getAttribute('value'));
        self::assertSame('motd.php?op=vote', $vote->item(0)?->closest('form')?->getAttribute('action'));
        self::assertStringNotContainsString('rule.gif', $motd->saveHtml());
        $this->assertLabelled($motd, 'motd');
        $this->assertNoItalics($motd, 'motd');
        self::assertSame(self::php('echo db_query("SELECT MAX(motddate) AS d FROM motd")[0]["d"];'),
            self::php('echo db_query("SELECT lastmotd FROM accounts WHERE acctid=?", true, [' . (int)self::$ids['staff'] . '])[0]["lastmotd"];'),
            'reading the MoTD clears its unread mark');
        foreach (['motd add' => 'motd.php?op=add', 'motd add poll' => 'motd.php?op=addpoll'] as $label => $url) {
            $this->assertLabelled($this->document($this->page($url)), $label);
        }

        $translator = $this->document($this->page(self::POPUPS['translator']));
        $this->assertLabelled($translator, 'translator');
        $primary = $translator->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length);
        self::assertSame('Save & Close', $primary->item(0)?->getAttribute('value'));
        foreach (['translator-uri', 'translator-text', 'translator-trans'] as $id) {
            self::assertNotNull($translator->querySelector('label[for="' . $id . '"]:not(.rz-sr)'), $id);
        }
    }

    /**
     * The Grotto and the editors: every control labelled; the staff's petition counts as badges, each status's count as
     * the database holds it, Unhandled the one --accent badge, in the header of a game page (since Maintenance task 13 a
     * staff page is in the staff shell, whose Petitions entry says how many wait in words: "Petitions, 3 waiting"); the
     * configuration page's sections as tabs without an index field (its form takes only declared settings); the
     * creature list a table in the content's scroll box; the moderation page the commentary list with each comment's
     * checkbox labelled and its Ban link kept.
     */
    public function testAdminScreens(): void
    {
        foreach (self::ADMIN as $label => $url) {
            $this->assertLabelled($this->document($this->page($url)), $label);
        }

        // Maintenance task 13: the Grotto (Staff home) is in the staff shell, with no badges; its Petitions entry says how many
        // petitions wait, in words. The badges stay in the header of the game's pages, as a staff member sees the village.
        $grotto = $this->document($this->page('staff/superuser.php'));
        self::assertNull($grotto->querySelector('.rz-petitioncount'));
        self::assertNull($grotto->querySelector('.rz-petition-badges'));
        $waiting = $grotto->querySelectorAll('nav.rz-staffnav a[href^="staff/viewpetition.php"] .rz-navlabel');
        self::assertSame(1, $waiting->length);
        self::assertSame('Petitions, 3 waiting', trim((string)$waiting->item(0)?->textContent));
        $village = $this->document($this->page('village.php'));
        $counts = json_decode(self::php('$c = array_fill(0, 8, 0); foreach (db_query("SELECT status, COUNT(*) AS c FROM petitions GROUP BY status") as $r) $c[(int)$r["status"]] = (int)$r["c"]; echo json_encode($c);'), true);
        // Maintenance task 15: each count shows its status's name in words, in the petition list's order (until then the
        // name was for screen readers only, and the screen showed eight bare numbers).
        $names = [5 => 'Top level', 4 => 'Escalated', 0 => 'Unhandled', 1 => 'In progress', 6 => 'Bug or suggestion', 7 => 'Awaiting points', 3 => 'Informational', 2 => 'Closed'];
        $badges = $village->querySelectorAll('.rz-petitioncount .rz-petition-badges .rz-badge.rz-petition-badge');
        self::assertSame(8, $badges->length);
        $n = 0;
        foreach ($names as $status => $name) {
            $badge = $badges->item($n++);
            self::assertNotNull($badge);
            self::assertSame($name . ' ' . $counts[$status], trim((string)$badge->textContent));
            self::assertSame($name, $badge->querySelector('.rz-petition-badge-name')?->textContent);
            self::assertNull($badge->querySelector('.rz-sr'));
            self::assertFalse($badge->hasAttribute('title'), $name);  // the name is on the screen, so no tooltip repeats it
            self::assertSame($status === 0, str_contains((string)$badge->getAttribute('class'), 'rz-petition-unhandled'), $name);
        }
        // The fixture's petitions, by status: on this class's own install, they are all there are.
        self::assertSame([0 => 3, 1 => 1, 2 => 2, 3 => 1, 4 => 1, 5 => 1, 6 => 0, 7 => 1], $counts);
        // Maintenance task 75 (issue #93): the first link opens the Grotto, the staff home (the User Editor until then).
        $first = $village->querySelector('.rz-petitioncount a.rz-staff-link');
        self::assertSame('staff/superuser.php', $first?->getAttribute('href'));
        self::assertSame('Grotto', trim((string)$first?->textContent));
        self::assertNull($village->querySelector('.rz-petitioncount a.rz-staff-link[href="staff/user.php"]'));
        self::assertNotNull($village->querySelector('.rz-petitioncount a.rz-staff-link[href="staff/viewpetition.php"]'));

        $configuration = $this->document($this->page('staff/configuration.php'));
        // Maintenance task 11: ten groups by task in place of 1.1.2's tabs. The group list links each group, and each
        // group is open (every setting shows without a script) with a heading that matches its link.
        $list = $configuration->querySelector('.rz-content nav.rz-settings-toc');
        self::assertNotNull($list);
        // The group links are fragments written with the page's address (maintenance task 164, issue #102), so the page's
        // <base> does not send them to the game's folder.
        $links = $list->querySelectorAll('a[href^="staff/configuration.php#rz-group-"]');
        self::assertSame(10, $links->length);
        foreach ($links as $link) {
            $group = $configuration->getElementById(substr((string)$link->getAttribute('href'), strlen('staff/configuration.php#')));
            self::assertNotNull($group, (string)$link->textContent);
            self::assertSame('details', strtolower($group->tagName));
            self::assertTrue($group->hasAttribute('open'), (string)$link->textContent);
            self::assertSame(str_replace("\u{A0}", ' ', trim((string)$link->textContent)), trim((string)$group->querySelector('summary h2')?->textContent));
        }
        self::assertSame('Server and mail', trim((string)$links->item(0)?->textContent));
        self::assertNull($configuration->querySelector('[role="tablist"]'));
        self::assertNull($configuration->querySelector('input[name="showFormTabIndex"]'));
        // Phase 6 task 18: the settings nothing reads are gone (N11), and so, since Maintenance task 11, are dictionary
        // and defaultsuperuser; beta, betaperplayer and charset leave the form (their rows stay, as code reads them). The
        // three sign-in limits are number fields inside their bounds (F4).
        foreach (['newdaycron', 'show_notices', 'notify_on_warn', 'notify_on_error', 'notify_address', 'notify_every', 'dictionary', 'defaultsuperuser'] as $name) {
            self::assertNull($configuration->querySelector('[name="' . $name . '"]'), $name);
        }
        foreach (['beta', 'betaperplayer', 'charset'] as $name) self::assertNull($configuration->querySelector('[name="' . $name . '"]'), $name);
        // Maintenance task 12: permacollect and tl_maxallowed leave the form with the line that showed collecttexts.
        foreach (['permacollect', 'tl_maxallowed', 'collecttexts'] as $name) self::assertNull($configuration->querySelector('[name="' . $name . '"]'), $name);
        self::assertStringNotContainsString('Collecting untranslated texts now', (string)$configuration->querySelector('.rz-content')?->textContent);
        self::assertStringNotContainsString('pavilion.php', (string)$configuration->querySelector('.rz-content')?->textContent);
        self::assertStringNotContainsString('Error Notification', (string)$configuration->querySelector('.rz-content')?->textContent);
        // Maintenance task 4: the limits on sign-ups, comments and player mail are number fields inside their bounds too;
        // Maintenance task 12: player mail's size and inbox limits and its age.
        foreach (['signin_fail_pair' => ['3', '100', '5'], 'signin_fail_address' => ['5', '1000', '20'], 'signin_fail_account' => ['20', '1000', '50'],
                     'signup_hourly' => ['1', '100', '5'], 'comment_post_limit' => ['1', '100', '6'], 'comment_post_window' => ['10', '3600', '60'],
                     'mail_send_limit' => ['1', '100', '10'], 'mail_send_window' => ['60', '86400', '600'],
                     'mailsizelimit' => ['1', '65535', '1024'], 'inboxlimit' => ['1', '10000', '50'], 'oldmail' => ['1', '3650', '14']] as $name => [$min, $max, $value]) {
            $field = $configuration->querySelector('input[name="' . $name . '"]');
            self::assertNotNull($field, $name);
            self::assertSame(['number', $min, $max, $value], [$field->getAttribute('type'), $field->getAttribute('min'), $field->getAttribute('max'), $field->getAttribute('value')], $name);
        }
        // Maintenance task 12: the village's and the inn's names hold no more than a stored location's 25 characters.
        foreach (['villagename', 'innname'] as $name) self::assertSame('25', $configuration->querySelector('input[name="' . $name . '"]')?->getAttribute('maxlength'), $name);
        self::assertNull($configuration->querySelector('.rz-content .rz-button-primary'), 'Save stays secondary');
        self::assertNotNull($configuration->querySelector('script[src^="assets/ui/showform.js?v="]'));

        $creatures = $this->document($this->page('staff/creatures.php'));
        // Maintenance task 16: the creatures and titles are staff lists (lib/admin_table.php). The Edit link and the
        // Delete button beside it sit in the row's Actions cell, where the staff list's phone rule makes each one a
        // 44 x 44 tap target (Phase 6 task 18's fix, N3, kept; test_ui_forms checks the rule), and the Delete asks first:
        // since maintenance task 20 on a page from the server, not in the browser.
        $table = $creatures->querySelector('.rz-content table.rz-admin-table');
        self::assertNotNull($table);
        self::assertNotNull($table->querySelector('td.rz-row-actions > .rz-actions > a[href^="staff/creatures.php?op=edit&creatureid="]'));
        self::assertNotNull($table->querySelector('td.rz-row-actions > .rz-actions > form[action^="staff/creatures.php?op=del&creatureid="] > button'));
        self::assertNull($table->querySelector('[data-rz-confirm]'));
        $titles = $this->document($this->page('staff/titleedit.php'));
        $table = $titles->querySelector('.rz-content table.rz-admin-table');
        self::assertNotNull($table);
        self::assertNotNull($table->querySelector('td.rz-row-actions > .rz-actions > a[href^="staff/titleedit.php?op=edit&id="]'));
        self::assertNotNull($table->querySelector('td.rz-row-actions > .rz-actions > form[action^="staff/titleedit.php?op=delete&id="] > button'));
        self::assertNull($table->querySelector('[data-rz-confirm]'));
        $edit = $this->document($this->page('staff/creatures.php?op=edit&creatureid={creature}'));
        self::assertNotNull($edit->querySelector('.rz-content form[action="staff/creatures.php?op=save"] table.rz-showform'));

        $moderate = $this->document($this->page('staff/moderate.php'));
        $comments = [];
        foreach ($moderate->querySelectorAll('.rz-content ul.rz-comments > li.rz-comment') as $item) {
            if (str_contains((string)$item->textContent, '(rzrender)')) { $comments[] = $item; }
        }
        self::assertCount(3, $comments);
        foreach ($comments as $item) {
            $box = $item->querySelector('input[type="checkbox"][name^="comment["]');
            self::assertNotNull($box);
            self::assertSame('Select this comment', trim((string)$moderate->querySelector('label[for="' . $box->getAttribute('id') . '"]')?->textContent));
            self::assertNotNull($item->querySelector('a[href^="staff/user.php?op=setupban&userid="]'));
        }
        self::assertNotNull($moderate->querySelector('.rz-content a[href="staff/moderate.php?area=rzrender"]'));
        self::assertNotNull($moderate->querySelector('label[for="reason0"]'));
    }

    // The fixture.

    /** The staff account and a pen pal, three letters, two MoTD items and a poll, petitions in each status, comments. */
    private static function fixture(): void
    {
        // Fixed ids, so the pages print the same ids every run.
        $make = function (string $login, int $superuser, int $acctid): int {
            $now = date('Y-m-d H:i:s');
            return (int)self::php('require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export($login, true) . ', ' . var_export(self::PASSWORD, true) . ');'
                . ' db_query("UPDATE accounts SET acctid=? WHERE acctid=?", true, [' . $acctid . ', $id]); db_query("UPDATE accounts_output SET acctid=? WHERE acctid=?", true, [' . $acctid . ', $id]);'
                . ' db_query("UPDATE accounts SET loggedin=1, laston=?, lasthit=?, superuser=?, lastmotd=?, regdate=?, lastip=?, uniqueid=? WHERE acctid=?", true, [' . var_export($now, true) . ', ' . var_export(date('Y-m-d H:i:s', time() + 60), true) . ', ' . $superuser . ', "2026-10-31 09:00:00", "2026-10-01 12:00:00", "127.0.0.1", "rzrender' . $acctid . '", ' . $acctid . ']); echo ' . $acctid . ';');
        };
        $staff = $make('RzStaff', self::STAFF, 910001);
        $pen = $make('RzPen', 0, 910002);
        $ids = ['staff' => (string)$staff, 'pen' => (string)$pen];
        $mail = function (int $id, int|string $from, string $subject, string $body, string $sent, int $seen) use ($staff): string {
            return self::php('db_query("INSERT INTO mail (messageid, msgfrom, msgto, subject, body, sent, seen) VALUES (?, ?, ?, ?, ?, ?, ?)", true, [' . $id . ', ' . var_export((string)$from, true) . ', ' . $staff . ', '
                . var_export($subject, true) . ', ' . var_export($body, true) . ', ' . var_export($sent, true) . ', ' . $seen . ']); echo ' . $id . ';');
        };
        $ids['read'] = $mail(920001, $pen, 'Supplies for the road', "Bring rope and two torches.\nWe leave at dawn.", '2026-10-30 08:15:00', 1);
        $ids['unread'] = $mail(920002, $pen, 'Meet me at the inn', "The bard plays tonight.\nSave me a seat by the fire.", '2026-10-31 18:40:00', 0);
        $ids['system'] = $mail(920003, 0, 'Your Clan Application', 'The clan has accepted you.', '2026-10-31 07:05:00', 0);
        $poll = self::php('require_once "src/Security/MotdPoll.php"; echo \Resurrection\Security\MotdPoll::encode(["body" => "Which road should the caravan take?", "opt" => ["The river road", "The mountain pass", "", ""]]);');
        foreach ([['Popup render fixture: the bridge is open', "The bridge over the river is open again.\nTravellers may pass at no charge.", '2026-10-29 10:00:00', 0, ''],
                  ['Popup render fixture: harvest fair', 'The harvest fair opens in the village square at noon.', '2026-10-30 12:00:00', 0, ''],
                  ['Popup render fixture: the caravan', $poll, '2026-10-31 08:00:00', 1, '']] as $n => [$title, $body, $date, $type]) {
            $ids['motd' . $n] = self::php('db_query("INSERT INTO motd (motditem, motdtitle, motdbody, motddate, motdtype, motdauthor) VALUES (?, ?, ?, ?, ?, ?)", true, [' . (930001 + $n) . ', ' . var_export($title, true) . ', ' . var_export($body, true) . ', ' . var_export($date, true) . ', ' . $type . ', ' . $staff . ']); echo ' . (930001 + $n) . ';');
        }
        self::php('db_query("INSERT INTO pollresults (choice, account, motditem) VALUES (?, ?, ?)", true, [1, ' . $pen . ', ' . $ids['motd2'] . ']);');
        // Petitions in each status: 0 unhandled (3), 1 in progress, 2 closed (2), 3 informational, 4 escalated, 5 top level, 7 awaiting points.
        foreach ([0, 0, 0, 1, 2, 2, 3, 4, 5, 7] as $n => $status) {
            // Dates a whole number of days ago, so their age reads the same ("2d") all day.
            $ids['petition'] = self::php('db_query("INSERT INTO petitions (petitionid, author, date, status, body, pageinfo, closedate, closeuserid, ip, id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", true, [' . (940001 + $n) . ', ' . $pen . ', ' . var_export(date('Y-m-d H:i:s', time() - (2 + $n % 3) * 86400), true) . ', ' . $status . ', '
                . var_export("Popup render fixture petition $n.\n[charname] RzPen\n[email] \n[description] The forest path is blocked.", true) . ', "", ' . var_export(date('Y-m-d H:i:s', time() - 86400), true) . ', 0, "127.0.0.1", "rzrender"]); echo ' . (940001 + $n) . ';');
        }
        foreach ([[$pen, 'Has anyone seen the healer today?'], [$staff, ':waves to the crowd.'], [$pen, 'The forest was quiet this morning.']] as $n => [$author, $text]) {
            self::php('db_query("INSERT INTO commentary (section, author, comment, postdate) VALUES (?, ?, ?, ?)", true, ["rzrender", ' . $author . ', ' . var_export($text, true) . ', ' . var_export(sprintf('2026-10-31 0%d:00:00', 8 + $n), true) . ']);');
        }
        $ids['creature'] = self::php('$r = db_query("SELECT MIN(creatureid) AS c FROM creatures"); echo $r[0]["c"];');
        self::$ids = $ids;
        $row = json_decode(self::php('echo json_encode(db_query("SELECT authversion, superuser FROM accounts WHERE acctid=?", true, [' . $staff . '])[0]);'), true);
        self::$staff = ['id' => 'rzpopup' . bin2hex(random_bytes(8)), 'acctid' => $staff, 'authversion' => (int)$row['authversion'], 'superuser' => (int)$row['superuser']];
    }

    /** The letters' read marks as the fixture made them, before each page (reading a letter marks it read). */
    private function resetMail(): void
    {
        self::php('db_query("UPDATE mail SET seen=1 WHERE messageid=?", true, [' . (int)self::$ids['read'] . ']); db_query("UPDATE mail SET seen=0 WHERE messageid IN (?, ?)", true, [' . (int)self::$ids['unread'] . ', ' . (int)self::$ids['system'] . ']);'
            . ' db_query("UPDATE accounts SET lastmotd=? WHERE acctid=?", true, ["2026-10-31 09:00:00", ' . (int)self::$ids['staff'] . ']);');
    }

    /**
     * A staff page answers at staff/<name>.php, but its page key stays the bare name (maintenance task 164, issue #102): the
     * link a page offers is written with the address, the allowed navigation the game stores for it is the key, and the
     * next request, whose $REQUEST_URI is the key, is let in. The same address stored as the allowed navigation does not
     * match the key, and the request is sent to badnav.php.
     */
    public function testAStaffPageIsAllowedUnderItsPageKeyAndNotUnderItsAddress(): void
    {
        $address = 'staff/user.php?op=edit&userid={pen}';
        $key = 'user.php?op=edit&userid=' . self::$ids['pen'];
        $allowed = $this->exchange($address, $key);
        self::assertSame(0, $allowed['code'], $allowed['err']);
        self::assertStringContainsString('</html>', $allowed['out']);
        self::assertSame('', $allowed['redirect']);

        $refused = $this->exchange($address, 'staff/' . $key);
        self::assertSame(0, $refused['code'], $refused['err']);
        self::assertStringNotContainsString('</html>', $refused['out'], 'the page is not shown');
        self::assertStringStartsWith('Redirected to badnav.php from user.php?op=edit&userid=' . self::$ids['pen'] . '.', $refused['redirect']);
    }

    /**
     * Every page the game draws has a base element for the game's folder first in its head, so a relative link, a form
     * action or a picture resolves from that folder, a staff page's too. The folder comes from the script path the server
     * reports: the site's root, or the sub-folder the game stands in, with the staff folder and the file name taken off.
     */
    public function testEveryPageCarriesABaseElementForTheGamesFolder(): void
    {
        $id = self::$ids['pen'];
        foreach (['village.php' => '/', 'staff/user.php?op=edit&userid=' . $id => '/'] as $url => $base) {
            $page = $this->exchange($url)['out'];
            self::assertStringContainsString('<head><base href="' . $base . '">', $page, $url);
            self::assertSame(1, substr_count($page, '<base '), $url);
        }
        foreach (['village.php', 'staff/user.php?op=edit&userid=' . $id, 'staff/superuser.php'] as $url) {
            $run = $this->exchange($url, null, '/game');
            self::assertSame(0, $run['code'], $url . ': ' . $run['err']);
            self::assertStringContainsString('<head><base href="/game/">', $run['out'], $url);
            self::assertSame(1, substr_count($run['out'], '<base '), $url);
            self::assertLessThan(strpos($run['out'], '<link rel="stylesheet"'), strpos($run['out'], '<base '), $url . ': the base comes before the first address');
        }
    }

    /**
     * A link that is only a fragment would lead to the game's folder under the base element, so the finished page names its
     * own address in front of it: the staff page's own, with the staff folder.
     */
    public function testFragmentLinksAreWrittenWithThePageAddress(): void
    {
        foreach (self::POPUPS + self::ADMIN as $label => $url) {
            $page = $this->page($url);
            self::assertStringNotContainsString('href="#', $page, $label);
            self::assertStringNotContainsString("href='#", $page, $label);
        }
        $configuration = $this->page('staff/configuration.php');
        self::assertSame(10, preg_match_all('/href="staff\/configuration\.php#rz-group-[a-z-]+"/', $configuration), 'the ten groups, linked with the staff page');
        $village = $this->page('village.php');
        self::assertStringContainsString('href="village.php#rz-content"', $village);
    }

    // Pages.

    /**
     * One GET in the staff session, with the URL's page key (staff/user.php?op=edit is user.php?op=edit) as the account's one
     * allowed navigation. The translator's pages (the
     * tool and the untranslated texts) run in a second session of the same account with the translator's flag added.
     */
    /**
     * Every stylesheet and script URL on a rendered page carries ?v= and its file's version (Phase 6 task 18, N1): the
     * first 12 hex characters of the file's SHA-256. At least the stylesheet and behaviors.js are on every page.
     */
    public static function assertAssetsVersioned(string $page, string $label): void
    {
        preg_match_all('#\b(?:href|src)="(assets/ui/[^"]+)"#', $page, $found);
        self::assertNotEmpty(array_filter($found[1], static fn (string $u): bool => str_starts_with($u, 'assets/ui/resurrection.css')), $label);
        self::assertNotEmpty(array_filter($found[1], static fn (string $u): bool => str_starts_with($u, 'assets/ui/behaviors.js')), $label);
        foreach ($found[1] as $url) {
            self::assertSame(1, preg_match('#\A(assets/ui/[a-z]+\.(?:css|js))\?v=([0-9a-f]{12})\z#', $url, $part), $label . ': ' . $url);
            self::assertSame(substr((string)hash_file('sha256', dirname(__DIR__, 2) . '/' . $part[1]), 0, 12), $part[2], $label . ': ' . $url);
        }
    }

    private function page(string $url): string
    {
        $run = $this->exchange($url);
        [$code, $out, $err] = [$run['code'], $run['out'], $run['err']];
        self::assertSame(0, $code, $url . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $url);
        self::assertStringContainsString('</html>', $out, $url . ': ' . substr($out, 0, 2000));
        self::assertAssetsVersioned($out, $url);
        if (getenv('RESURRECTION_POPUP_RENDER_DUMP')) {
            file_put_contents(getenv('RESURRECTION_POPUP_RENDER_DUMP') . '/' . preg_replace('/[^a-z0-9]+/i', '-', $url) . '.html', $out);
        }
        return $out;
    }

    /**
     * One GET in the staff session and what came of it, without any check. $allowed is the one allowed navigation the
     * account holds (the URL's page key unless a test names another), and $folder the folder the game stands in on the
     * server ('' for the site's root, '/game' for a sub-folder: the script path carries it, as the web server's does).
     *
     * The CLI keeps no headers, so a redirect shows in the game's own record of it, the session's debug line ("Redirected to
     * ... from ..."), which the page's shutdown writes down as 'redirect'.
     *
     * @return array{code: int, out: string, err: string, redirect: string}
     */
    private function exchange(string $url, ?string $allowed = null, string $folder = ''): array
    {
        $url = strtr($url, array_combine(array_map(fn ($k) => '{' . $k . '}', array_keys(self::$ids)), array_values(self::$ids)));
        $s = self::$staff;
        if (str_starts_with($url, 'staff/translatortool.php') || str_starts_with($url, 'staff/untranslated.php')) { $s['id'] .= 't'; $s['superuser'] |= self::TRANSLATOR; }
        $this->resetMail();
        $allowed ??= \Resurrection\Http\PageAddress::key($url);
        self::php('db_query("UPDATE accounts SET allowednavs=?, restorepage=?, laston=?, lasthit=?, superuser=? WHERE acctid=?", true, [serialize([' . var_export($allowed, true) . ' => true]), "", '
            . var_export(date('Y-m-d H:i:s'), true) . ', ' . var_export(date('Y-m-d H:i:s', time() + 60), true) . ', ' . $s['superuser'] . ', ' . $s['acctid'] . ']);');
        [$script, $query] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($query, $get);
        $uri = $folder . '/' . $script . ($query === '' ? '' : '?' . $query);
        $headers = self::$work . '/headers.txt';
        if (is_file($headers)) { unlink($headers); }
        file_put_contents(self::$work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '$folder/$script', 'PHP_SELF' => '$folder/$script', 'REQUEST_URI' => " . var_export($uri, true) . ", 'QUERY_STRING' => " . var_export($query, true) . ",\n" .
            "    'REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = " . var_export($get, true) . ";\n" .
            "\$_POST = [];\n" .
            "session_save_path(" . var_export(self::$tree . '/.sessions', true) . "); session_id(" . var_export($s['id'], true) . "); session_start();\n" .
            "if (!isset(\$_SESSION['session'])) \$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$s['acctid']}, 'loggedin' => true]],\n" .
            "    'auth_version' => {$s['authversion']}, 'auth_privileges' => {$s['superuser']}];\n" .
            "\$_SESSION['session']['debug'] = '';\n" .
            "register_shutdown_function(static function () { file_put_contents(" . var_export($headers, true) . ", (string)(\$_SESSION['session']['debug'] ?? '')); });\n" .
            "mt_srand(20261101);\n" .
            "require '$script';\n");
        [$code, $out, $err] = self::process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.save_path=' . self::$tree . '/.sessions', self::$work . '/page.php'], self::$tree);
        return ['code' => $code, 'out' => $out, 'err' => $err, 'redirect' => is_file($headers) ? (string)file_get_contents($headers) : ''];
    }

    private function document(string $page): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR);
    }

    // Checks.

    /**
     * The mail tabs: real links, the current one aria-selected.
     *
     * @param array<string, string> $tabs label => link
     */
    private function assertTabs(\Dom\HTMLDocument $document, array $tabs, string $current): void
    {
        $found = [];
        foreach ($document->querySelectorAll('.rz-content nav.rz-mailtabs [role="tablist"] a[role="tab"]') as $tab) {
            $label = trim((string)$tab->textContent);
            $found[$label] = $tab->getAttribute('href');
            self::assertSame($label === $current ? 'true' : 'false', $tab->getAttribute('aria-selected'), $label);
            self::assertStringContainsString('rz-tab-button', (string)$tab->getAttribute('class'));
        }
        self::assertSame($tabs, $found);
    }

    /** No italics anywhere in the content (1.1.2's mail note left `i open to the page's end). */
    private function assertNoItalics(\Dom\HTMLDocument $document, string $label): void
    {
        self::assertNull($document->querySelector('.rz-content i, .rz-content em'), $label . ': no italics');
    }

    /** Every visible control in the content has a label (around it or naming its id), and each id is used once. */
    private function assertLabelled(\Dom\HTMLDocument $document, string $label): void
    {
        foreach ($document->querySelectorAll('.rz-content input, .rz-content select, .rz-content textarea') as $control) {
            $type = strtolower((string)$control->getAttribute('type'));
            if ($control->tagName === 'INPUT' && in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)) { continue; }
            $id = (string)$control->getAttribute('id');
            $bound = $control->closest('label') !== null
                || ($id !== '' && $document->querySelector('label[for="' . addcslashes($id, '"\\') . '"]') !== null);
            self::assertTrue($bound, $label . ': ' . $control->tagName . ' ' . $control->getAttribute('name') . ' has no label');
            if ($id !== '') {
                self::assertSame(1, $document->querySelectorAll('[id="' . addcslashes($id, '"\\') . '"]')->length, $label . ': id ' . $id . ' is used once');
            }
        }
    }

    // Processes.

    /** Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. */
    private static function php(string $code): string
    {
        $preamble = 'require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = self::process([PHP_BINARY, '-r', $preamble . ' ' . $code], self::$tree);
        if ($exit !== 0 || $err !== '') { throw new \RuntimeException("exit $exit: $err$out"); }
        return $out;
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private static function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('proc_open failed'); }
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    /** Drops this class's install and puts back the install set aside, as it was. */
    private static function restore(): void
    {
        if (self::$owned) self::php('foreach (array_map(fn ($r) => (string)reset($r), db_query("SHOW TABLES")) as $t) db_query("DROP TABLE " . db_identifier($t));');
        self::$owned = false;
        if (self::$aside === '') { return; }
        // Each table as it was: its definition (with its next auto-increment value), then its rows, values bound.
        self::php('foreach (json_decode(file_get_contents(' . var_export(self::$aside, true) . '), true) as $table) {'
            . ' db_query($table["create"]);'
            . ' foreach (array_chunk($table["rows"], 100) as $rows) {'
            . '  $columns = array_keys($rows[0]); $one = "(" . implode(",", array_fill(0, count($columns), "?")) . ")";'
            . '  $values = []; foreach ($rows as $row) foreach ($row as $v) $values[] = $v === null ? null : base64_decode($v);'
            . '  db_query("INSERT INTO " . db_identifier($table["name"]) . " (" . implode(",", array_map("db_identifier", $columns)) . ") VALUES " . implode(",", array_fill(0, count($rows), $one)), true, $values); } }');
        self::$aside = '';
    }

    /** Saves every table of the install another test left (definition and rows) to $file, then drops them. */
    private static function setAside(string $file): void
    {
        self::php('$out = []; foreach (array_map(fn ($r) => (string)reset($r), db_query("SHOW TABLES")) as $t) {'
            . ' $create = db_query("SHOW CREATE TABLE " . db_identifier($t))[0]["Create Table"];'
            . ' $rows = array_map(fn ($row) => array_map(fn ($v) => $v === null ? null : base64_encode((string)$v), $row), db_query("SELECT * FROM " . db_identifier($t)));'
            . ' $out[] = ["name" => $t, "create" => $create, "rows" => $rows]; }'
            . ' file_put_contents(' . var_export($file, true) . ', json_encode($out, JSON_THROW_ON_ERROR)); chmod(' . var_export($file, true) . ', 0600);'
            . ' foreach ($out as $table) db_query("DROP TABLE " . db_identifier($table["name"]));');
        self::$aside = $file;
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { self::remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
