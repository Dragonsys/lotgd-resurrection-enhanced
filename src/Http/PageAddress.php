<?php
declare(strict_types=1);
namespace Resurrection\Http;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Where a page answers, and how the game names it (maintenance task 164, issue #102).
 *
 * The staff pages live in staff/ and answer at staff/<name>.php; every other page answers in the game's own folder.
 * The game keeps two spellings of one page, on purpose:
 *
 * - The page key is the bare file name and its query (`user.php?op=edit`): `$SCRIPT_NAME`, `$REQUEST_URI`, the
 *   header- and footer- hook names, the translation namespace of a page, and the keys of the stored `allowednavs`. A
 *   staff page keeps the key it had when it stood in the game's folder, so no stored translation, hook or allowed
 *   link changes.
 * - The address is what a browser is sent to (`staff/user.php?op=edit`): every link, form action, redirect and the
 *   stored `restorepage`.
 *
 * key() turns either spelling into the key and address() turns either into the address. The two never disagree on a
 * name, because no staff page shares its file name with a page in the game's folder.
 *
 * Every page the game draws carries a `<base href>` for the game's folder, so a link, a form action or a picture in
 * a staff page resolves from the game's folder like it does in any other page (baseTag()). A link that is only a
 * fragment, `#top`, would then lead to the game's folder, so fragmentLinks() writes the page's own address in front.
 */
final class PageAddress
{
    public const string STAFF_FOLDER = 'staff';

    /** @var list<string> The pages that answer in staff/, by file name. */
    public const array STAFF_PAGES = [
        'armoreditor.php', 'badword.php', 'bios.php', 'companions.php', 'configuration.php', 'creatures.php',
        'donators.php', 'gamelog.php', 'gamereset.php', 'masters.php', 'moderate.php', 'modules.php', 'mounts.php',
        'referers.php', 'stats.php', 'superuser.php', 'taunt.php', 'titleedit.php', 'translatortool.php',
        'untranslated.php', 'user.php', 'viewpetition.php', 'weaponeditor.php',
    ];

    /** Whether a bare file name (no folder, no query) is one of the staff pages. */
    public static function isStaffPage(string $file): bool
    {
        return in_array($file, self::STAFF_PAGES, true);
    }

    /**
     * The page a link starts with, split into: whether the staff folder was written, the file name, and the rest (the
     * query and fragment). Null for anything that is not a plain relative address of a PHP page: a scheme, a leading
     * slash, a parent folder, another folder.
     *
     * @return array{0: bool, 1: string, 2: string}|null
     */
    private static function split(string $link): ?array
    {
        if (preg_match('/\A(?:\.\/)?(staff\/)?([A-Za-z0-9_-]+\.php)(?=\z|[?#])(.*)\z/s', $link, $match) !== 1) return null;
        return [$match[1] !== '', $match[2], $match[3]];
    }

    /** The page's address: a staff page's link gets its folder, any other link is returned as it is. */
    public static function address(string $link): string
    {
        $parts = self::split($link);
        if ($parts === null || !self::isStaffPage($parts[1])) return $link;
        return self::STAFF_FOLDER . '/' . $parts[1] . $parts[2];
    }

    /** The page's key: a staff page's folder is taken off, any other link is returned as it is. */
    public static function key(string $link): string
    {
        $parts = self::split($link);
        if ($parts === null || !$parts[0] || !self::isStaffPage($parts[1])) return $link;
        return $parts[1] . $parts[2];
    }

    /** The server's script path without anything after the .php (PATH_INFO) and with forward slashes. */
    private static function scriptPath(string $scriptName): string
    {
        $path = str_replace('\\', '/', $scriptName);
        $at = strpos($path, '.php/');
        return $at === false ? $path : substr($path, 0, $at + 4);
    }

    /** Whether the request's script path is a staff page's: the staff folder, then the page's file name. */
    public static function isStaffRequest(string $scriptName): bool
    {
        $parts = explode('/', self::scriptPath($scriptName));
        $file = (string)array_pop($parts);
        return self::isStaffPage($file) && $parts !== [] && end($parts) === self::STAFF_FOLDER;
    }

    /**
     * The game's folder as a path from the site's root, with the closing slash: `/` for a game in the site's root,
     * `/game/` for one in a sub-folder. It comes from the server's script path, never from anything the visitor
     * chooses: a staff page's folder and file name are taken off, and so is anything after the .php.
     */
    public static function rootPath(string $scriptName): string
    {
        $parts = explode('/', self::scriptPath($scriptName));
        array_pop($parts);
        if (self::isStaffRequest($scriptName)) array_pop($parts);
        $segments = array_values(array_filter($parts, static fn (string $part): bool => $part !== '' && $part !== '.' && $part !== '..'));
        return '/' . ($segments === [] ? '' : implode('/', array_map('rawurlencode', $segments)) . '/');
    }

    /** The `<base>` element for a page: the game's folder, so every relative address in the page resolves from it. */
    public static function baseTag(string $scriptName): string
    {
        return '<base href="' . htmlspecialchars(self::rootPath($scriptName), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }

    /** A page's head with the base element first in it, before any element that holds an address. */
    public static function withBase(string $header, string $scriptName): string
    {
        $tag = strtr(self::baseTag($scriptName), ['\\' => '\\\\', '$' => '\\$']);
        $done = preg_replace('/<head(?:\s[^>]*)?>/i', '$0' . $tag, $header, 1);
        return is_string($done) ? $done : $header;
    }

    /**
     * Where a redirect goes. A page in the game's folder resolves a relative address from that folder, as it always
     * has; a staff page would resolve it from staff/, so for a request to one the address is made relative to the
     * site's root instead. An address that already has a scheme or a leading slash is returned as it is.
     */
    public static function location(string $location, string $scriptName): string
    {
        if (!self::isStaffRequest($scriptName)) return $location;
        if ($location === '' || $location[0] === '/' || $location[0] === '#' || preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*:/', $location) === 1) return $location;
        return self::rootPath($scriptName) . (str_starts_with($location, './') ? substr($location, 2) : $location);
    }

    /**
     * The finished page with each link that is only a fragment (`href="#top"`) given the page's own address, because
     * the base element would make it lead to the game's folder. $address is the page as the browser asked for it,
     * relative to the game's folder.
     *
     * The address is the request's own, so it is used only when it has the shape of a game page: a plain page file name
     * (with the staff folder in front of it, perhaps), then any query. Anything else, such as a path that starts with a
     * scheme (`javascript:`), leaves the links as they are. The query is written into the attribute as escaped text.
     */
    public static function fragmentLinks(string $html, string $address): string
    {
        if (!str_contains($html, 'href="#') && !str_contains($html, "href='#")) return $html;
        if (preg_match('/\A(?:staff\/)?[A-Za-z0-9_-]+\.php(?:\?.*)?\z/s', $address) !== 1) return $html;
        $page = htmlspecialchars($address, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return strtr($html, ['href="#' => 'href="' . $page . '#', "href='#" => "href='" . $page . '#']);
    }
}
