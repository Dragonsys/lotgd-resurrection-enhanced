<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The source link. 1.1.2's "View PHP Source" pointed at source.php, its own source viewer; Resurrection removed that
 * viewer, so the link points at the public source instead, and since maintenance task 28 it is the version line, in
 * place of a link of its own: since task 29 the name and the version, "Resurrection Enhanced 1.1.1-dev"
 * (Version::display()). LICENSE.txt's terms for public hosting include "make
 * any and ALL changes which you make to the game available on request (note this doesn't have to be available via
 * the online source display link ...)"; an operator who changes the game can set `sourceurl` to their own modified
 * source. This describes the link, not the license: read LICENSE.txt for its terms.
 */
// This modified version's repository (maintenance task 35: before it, Resurrection's, https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection).
const RESURRECTION_SOURCE_URL = 'https://github.com/Dragonsys/lotgd-resurrection-enhanced';

/**
 * A source URL fit for the link: http or https, a host name or IP address, an optional port, then an optional path,
 * query or fragment without whitespace, control characters, quotes, angle brackets, backslashes or backticks; no
 * user info. Returns it unchanged, or null.
 */
function resurrection_valid_source_url(string $url): ?string {
    if (strlen($url) > 255 || !preg_match('#\Ahttps?://([^/:?\#@\[\]]+|\[[0-9A-Fa-f:.]+\])(?::([0-9]{1,5}))?([/?\#][^\x00-\x20\x7f"\'<>\\\\`]*)?\z#i', $url, $match)) return null;
    $host = $match[1];
    $ip = str_starts_with($host, '[') ? filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) : filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
    $name = preg_match('/\A(?=.{1,253}\z)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\z/', $host) === 1;
    if ($ip === false && !$name) return null;
    if (isset($match[2]) && $match[2] !== '' && ((int)$match[2] < 1 || (int)$match[2] > 65535)) return null;
    return $url;
}

/**
 * The configured `sourceurl`, or this version's public repository when it is unset or not a valid http(s) URL.
 * Reads the stored value only: getsetting() would save its default while a page renders.
 */
function resurrection_source_url(): string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    if (!isset($settings['sourceurl'])) return RESURRECTION_SOURCE_URL;
    return resurrection_valid_source_url((string)$settings['sourceurl']) ?? RESURRECTION_SOURCE_URL;
}

/** The template's {source} link: the version line, name and version (Version::display()), the URL escaped. */
function resurrection_source_link(): string {
    require_once __DIR__ . '/../src/Version.php';
    $url = htmlspecialchars(resurrection_source_url(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return "<a href='$url' target='_blank' rel='noopener noreferrer'>" . \Resurrection\Version::display() . "</a>";
}

/**
 * The license files a page may link the same way (maintenance task 22: the License page links them at this version's
 * tag): 1.1.2's LICENSE.txt, the project's NOTICE and the art's license. Each is linked whole, with no section.
 */
const RESURRECTION_LICENSE_FILES = ['LICENSE.txt', 'NOTICE', 'assets/LICENSE'];

/**
 * A project document, online at this version's tag (Phase 6 task 16, R2). The documents are not on the server: they
 * ship beside the upload in the release package, never in the docroot, so a page that sends an operator to one links
 * it in the public repository at the tag the running code was cut from (`v` and src/Version.php), or at `main` while
 * the version is a -dev one, which is never tagged (Version::docRef(), Phase 6 task 34). $path is the
 * document's path in the repository (`docs/HOST-GUIDE.md`, or one of the license files above, which take no section)
 * and $section an optional heading anchor (`9-upgrade`).
 * tests/unit/DocLinkTest.php checks that every document linked this way exists and has that heading, and that no
 * shipped text names a document any other way.
 *
 * The update notice (maintenance task 7, lib/update_check.php) links the document at a newer release's tag instead:
 * $version is that release (MAJOR.MINOR.PATCH, linked at `v` and it), and $repository the repository on GitHub that
 * the update check asks (https://github.com/OWNER/REPO; this project's own unless the configuration file names a fork).
 */
function resurrection_doc_url(string $path, string $section = '', ?string $version = null, string $repository = RESURRECTION_SOURCE_URL): string {
    $license = in_array($path, RESURRECTION_LICENSE_FILES, true);
    if ((!$license && preg_match('#\Adocs/[A-Za-z0-9][A-Za-z0-9._-]*\.md\z#', $path) !== 1) || preg_match('#\A[a-z0-9-]*\z#', $section) !== 1
        || ($license && $section !== '')) {
        throw new InvalidArgumentException('Not a project document.');
    }
    require_once __DIR__ . '/../src/Version.php';
    if ($version !== null && !\Resurrection\Version::isRelease($version)) throw new InvalidArgumentException('Not a release.');
    if (preg_match('#\Ahttps://github\.com/[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9._-]{1,100}\z#', $repository) !== 1 || str_ends_with($repository, '/.') || str_ends_with($repository, '/..')) {
        throw new InvalidArgumentException('Not a repository on GitHub.');
    }
    return $repository . '/blob/' . \Resurrection\Version::docRef($version ?? \Resurrection\Version::CURRENT) . '/' . $path . ($section !== '' ? '#' . $section : '');
}

/** The same as a link that opens in place, the label and the URL escaped. */
function resurrection_doc_link(string $path, string $label, string $section = ''): string {
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<a href="' . $escape(resurrection_doc_url($path, $section)) . '">' . $escape($label) . '</a>';
}
