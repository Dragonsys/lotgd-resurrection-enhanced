<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/gamelog.php';
require_once __DIR__ . '/petition_admin.php';

/*
 * Retention that ran only when someone opened a page (Maintenance task 5, the gap list's C6 and D9): old referers, old
 * news, and petitions closed for 7 days. Daily maintenance runs these now (lib/newday/newday_runonce.php), so the data
 * goes whether or not anyone opens referers.php, news.php or viewpetition.php; those pages still run their own
 * cleanups as well, unchanged. Open petitions and permanent bans are kept, as in 1.1.2.
 */

/**
 * Referers not seen for a month (1.1.2's rule, which lib/referer_tracking.php runs at random when a new referer
 * arrives) and, while `expirecontent` is above 0, not seen for that many days (referers.php's rule). Returns how many.
 */
function resurrection_referers_cleanup(?int $now = null): int {
    $now ??= time();
    $cutoff = (int)strtotime('-1 month', $now);
    $expire = (int)getsetting('expirecontent', 180);
    if ($expire > 0) $cutoff = max($cutoff, (int)strtotime('-' . $expire . ' days', $now));
    db_query('DELETE FROM ' . db_prefix('referers') . ' WHERE last<?', true, [date('Y-m-d H:i:s', $cutoff)]);
    return db_affected_rows();
}

/** News older than `expirecontent` days, while it is above 0 (news.php's 1.1.2 rule). Returns how many. */
function resurrection_news_cleanup(?int $now = null): int {
    $now ??= time();
    $expire = (int)getsetting('expirecontent', 180);
    if ($expire <= 0) return 0;
    db_query('DELETE FROM ' . db_prefix('news') . ' WHERE newsdate<?', true, [date('Y-m-d H:i:s', (int)strtotime('-' . $expire . ' days', $now))]);
    return db_affected_rows();
}

/**
 * Daily maintenance's part: the three cleanups, each with a game log line when it removed something. Closed petitions go
 * with their staff discussion through resurrection_petition_cleanup() (lib/petition_admin.php), the same function the
 * petition list runs.
 */
function resurrection_page_retention_cleanup(): void {
    $referers = resurrection_referers_cleanup();
    if ($referers > 0) gamelog('Deleted ' . $referers . ' old referers.', 'maintenance');
    $news = resurrection_news_cleanup();
    if ($news > 0) gamelog('Deleted ' . $news . ' old news lines.', 'maintenance');
    $petitions = resurrection_petition_cleanup();
    if ($petitions > 0) gamelog('Deleted ' . $petitions . ' petitions closed for 7 days.', 'maintenance');
}
