<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Dag Durnick's bounty board (issue #40): four public lists, read from the bounty table, the notoriety and inn attack
 * counts the module keeps for each player (their user preferences), and the gold in a player's hand. Staff accounts
 * (as the Hall of Fame leaves them out) and locked accounts are never listed. Gold in the bank is never read.
 */

/** The gold bands the Gold hoarders list shows, lowest first: a player is listed in the highest band their gold in hand reaches. */
function dag_board_bands(): array {
    return [1000, 5000, 10000, 50000, 100000, 1000000];
}

/** The band a player's gold in hand reaches, or null below the lowest. Only the band is ever shown, never the amount. */
function dag_board_band(int $gold): ?int {
    $reached = null;
    foreach (dag_board_bands() as $band) { if ($gold >= $band) $reached = $band; }
    return $reached;
}

/** How many players each section lists: the setting, kept to 1 through 50. */
function dag_board_size(): int {
    return max(1, min(50, (int)get_module_setting('boardsize', 'dag')));
}

/** The accounts the board may list, as a condition on the alias a: not locked, not staff (the Hall of Fame's own rule). */
const DAG_BOARD_PUBLIC = 'a.locked=0 AND (a.superuser & ' . SU_HIDE_FROM_LEADERBOARD . ') = 0';

/**
 * One section's rows, best first. Each row is [name, value]; the value is gold on the open bounties of Most wanted, a
 * score for Most notorious and Inn attackers, and the gold in hand (the caller shows its band only) for Gold hoarders.
 * @return list<array{name:string,value:int}>
 */
function dag_board_rows(string $section, ?int $limit = null): array {
    $limit ??= dag_board_size();
    switch ($section) {
        case 'wanted':
            $rows = db_query("SELECT a.name AS name, SUM(b.amount) AS score FROM " . db_prefix('bounty') . " b INNER JOIN " . db_prefix('accounts') . " a ON a.acctid=b.target"
                . " WHERE b.status=? AND b.setdate<=? AND " . DAG_BOARD_PUBLIC . " GROUP BY a.acctid, a.name ORDER BY score DESC, a.acctid ASC LIMIT ?", true,
                [DAG_BOUNTY_OPEN, date('Y-m-d H:i:s'), $limit]);
            break;
        case 'notorious':
        case 'inn':
            $rows = db_query("SELECT a.name AS name, CAST(p.value AS UNSIGNED) AS score FROM " . db_prefix('module_userprefs') . " p INNER JOIN " . db_prefix('accounts') . " a ON a.acctid=p.userid"
                . " WHERE p.modulename='dag' AND p.setting=? AND CAST(p.value AS UNSIGNED) > 0 AND " . DAG_BOARD_PUBLIC . " ORDER BY score DESC, a.acctid ASC LIMIT ?", true,
                [$section === 'inn' ? 'innattacks' : 'notoriety', $limit]);
            break;
        case 'hoarders':
            $rows = db_query("SELECT a.name AS name, a.gold AS score FROM " . db_prefix('accounts') . " a WHERE a.gold >= ? AND " . DAG_BOARD_PUBLIC . " ORDER BY a.gold DESC, a.acctid ASC LIMIT ?",
                true, [dag_board_bands()[0], $limit]);
            break;
        default:
            throw new InvalidArgumentException('Unknown bounty board section.');
    }
    return array_map(static fn (array $row): array => ['name' => (string)$row['name'], 'value' => (int)$row['score']], $rows);
}

/** One section as a table that fits a phone's width: a caption, header cells, and a line that says so when it is empty. */
function dag_board_section(string $title, string $valueHeader, array $rows, string $empty, bool $band = false): void {
    $rank = translate_inline("Rank");
    $name = translate_inline("Name");
    rawoutput("<table border=0 cellpadding=2 cellspacing=1" . resurrection_presentation("grid-fit") . ">");
    rawoutput("<caption><b>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</b></caption>");
    if ($rows === []) {
        rawoutput("<tr class='trlight'><td>");
        output_notl("%s", $empty);
        rawoutput("</td></tr></table><br>");
        return;
    }
    rawoutput("<tr class='trhead'><th scope='col'>$rank</th><th scope='col'>$name</th><th scope='col'>" . htmlspecialchars($valueHeader, ENT_QUOTES, 'UTF-8') . "</th></tr>");
    foreach ($rows as $i => $row) {
        rawoutput("<tr class='" . ($i % 2 ? "trdark" : "trlight") . "'><td>");
        output_notl("%s", $i + 1);
        rawoutput("</td><td>");
        output_notl("`&%s`0", $row['name']);
        rawoutput("</td><td>");
        if ($band) {
            output_notl("%s", sprintf_translate("over %s gold", number_format((int)dag_board_band($row['value']))));
        } else {
            output_notl("`^%s`0", number_format($row['value']));
        }
        rawoutput("</td></tr>");
    }
    rawoutput("</table><br>");
}

/** The whole board: Dag's line, then the four sections. */
function dag_board_page(): void {
    output("Dag Durnick jerks a thumb at a plank nailed to the wall, scratched over with names.`n");
    output("`7\"Th' board.  Who be wanted, who be causin' th' most trouble, who be creepin' into rooms at night, an' who be carryin' a heavy purse.  Names only, mind.  Dag don't be tellin' a thief what's in a purse, only roughly how heavy.\"`0`n`n");
    dag_board_section(translate_inline("Most wanted"), translate_inline("Gold on their head"), dag_board_rows('wanted'),
        translate_inline("Nobody has a price on their head right now."));
    dag_board_section(translate_inline("Most notorious"), translate_inline("Notoriety"), dag_board_rows('notorious'),
        translate_inline("Nobody has made a name for themselves yet."));
    dag_board_section(translate_inline("Inn attackers"), translate_inline("Inn attacks"), dag_board_rows('inn'),
        translate_inline("Nobody has crept into a room at night."));
    dag_board_section(translate_inline("Gold hoarders"), translate_inline("Gold in hand"), dag_board_rows('hoarders'),
        translate_inline("Nobody is carrying a heavy purse."), true);
}

/**
 * The bounties a player won, as a table (target and gold): on the page that lists what waits at Dag's and on the page
 * that shows what was collected. A target whose account is gone is named so. Returns the gold in the list.
 * @param list<array{id:int,target:int,amount:int}> $bounties
 */
function dag_bounty_owed_table(array $bounties): int {
    $target = translate_inline("Target");
    $gold = translate_inline("Gold");
    rawoutput("<table border=0 cellpadding=2 cellspacing=1" . resurrection_presentation("grid-fit") . ">");
    rawoutput("<caption><b>" . htmlspecialchars(translate_inline("Bounties you won"), ENT_QUOTES, 'UTF-8') . "</b></caption>");
    rawoutput("<tr class='trhead'><th scope='col'>$target</th><th scope='col'>$gold</th></tr>");
    $total = 0;
    foreach (array_values($bounties) as $i => $bounty) {
        $rows = db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$bounty['target']]);
        rawoutput("<tr class='" . ($i % 2 ? "trdark" : "trlight") . "'><td>");
        if ($rows) output_notl("`&%s`0", (string)$rows[0]['name']);
        else output("`7A deleted character`0");
        rawoutput("</td><td>");
        output_notl("`^%s`0", number_format($bounty['amount']));
        rawoutput("</td></tr>");
        $total += $bounty['amount'];
    }
    rawoutput("</table>");
    return $total;
}
