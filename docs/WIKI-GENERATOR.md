# The wiki generator

The game has a wiki of its own, the `LoGD:` pages on https://games.dragonsys.org/wiki/. Its tables (the forest creatures, the
weapons, the masters and so on) are too long to keep by hand and would drift from the game, so a script builds them
from the game's own data. This page says how to build and publish them, and which pages the generator owns. The wiki's
own setup, its namespaces and its bot accounts are described in the Game List's `docs/WIKI.md`.

The generator is a tool for my own computer. It lives in `scripts/wiki/`, it is on the host guide's "Do not upload" list,
and a game's server never has it. Building sends nothing anywhere. Publishing is a separate step that I run myself.

## Building

The pages have to match what a player sees on a new game, so the generator reads a freshly installed game, never a live
one that staff have edited. The easy way is the helper, which starts a throwaway MariaDB on its own port, installs the
game into it, builds, and stops the database by its process id when it is done:

```sh
scripts/wiki/fresh-build.sh                # writes wiki-build/
scripts/wiki/fresh-build.sh --port 3340 --out /some/folder
```

By hand it is the same three steps. Make an empty database, install into it with
`php scripts/install.php --write-config --modules=recommended /absolute/dbconnect.php` (the usual `DB_HOST`, `DB_USER`,
`DB_PASS`, `DB_NAME` and `DB_PREFIX` in the environment, and an administrator login and password), then run

```sh
php scripts/wiki/build.php --config /absolute/dbconnect.php [--out wiki-build]
```

It prints how many creatures, weapons, armor pieces, masters, mounts, companions and titles it read, and how many pages
and uploads it wrote. A fresh install gives 288 creatures, 195 weapons, 195 armor pieces, 14 masters, 3 mounts, 3
companions and 32 titles. The output folder, `wiki-build/`, is ignored by Git. It holds `pages/` (one `.wiki` file for each
page), `files/` (the description of each upload) and `manifest.json`, which lists every title and every upload the build
owns, with checksums. The same game always gives the same bytes: nothing in a page is a date. Building again into the same
folder replaces the earlier build, and a folder that holds anything else is refused.

## Publishing

Publishing uses the bot tool of the games-list repository, `scripts/wiki_bot.php`, through the `logd` bot. Tell the script
where both live in the environment:

```sh
export GAMES_LIST_DIR=/mnt/c/Users/webma/Documents/GitHub/games-list
export WIKI_BOTS_DIR=/mnt/c/Users/webma/.wiki
php scripts/wiki/publish.php --dry-run                # lists every command and sends nothing
php scripts/wiki/publish.php --only uploads           # the portraits first, if I want to look at them on the wiki
php scripts/wiki/publish.php                          # uploads, categories, templates, then the pages
```

`--only templates` sends the templates and categories alone, `--only pages` the pages alone, `--replace` lets an upload
overwrite a file that differs, and `--keep-going` carries on after a failure (it stops at the first one otherwise). The
bot signs in first (`whoami` is shown), and a put or an upload that changes nothing says so, so running it again is
harmless. `WIKI_BOT_NAME` names another bot; it is `logd` by default.

The publisher reads only the manifest, and it refuses any title that is not `LoGD:...`, `Template:LoGD ...` or
`Category:LoGD ...`, and any file that is not called `LoGD ... .webp`. A hand-written page of any game, and every page of
another namespace, is out of its reach.

About 350 pictures go up with the first batch (38 MB, under the wiki's 100 MB limit for one file). MediaWiki makes a
thumbnail of each picture for each size a page shows it at, so check File Usage in cPanel before and after, because the
host stops writing at 200,000 files.

## The pages

| Title | What it is |
|-------|------------|
| `LoGD:Monsters` | The overview: a table of the 18 levels and an alphabetical list of every creature |
| `LoGD:Monsters/Level 1` to `Level 18` | One table for each level, with a small portrait for each creature |
| `LoGD:Monsters/<Creature name>` | One page for each forest creature, with `Template:LoGD monster` |
| `LoGD:Monsters/Green Dragon` | The dragon's starting stats and how a dragon kill toughens the next one |
| `LoGD:Monsters/<name>` as a list of choices | Only where two creatures share a name (the seed has two called Loneliness) |
| `LoGD:Weapons`, `LoGD:Armor`, `LoGD:Armour` | The shops' stock, one table for each of the 13 dragon-kill tiers; the last is a redirect |
| `LoGD:Masters`, `LoGD:Masters/<Name>` | The 14 masters, with `Template:LoGD master` |
| `LoGD:Mounts`, `LoGD:Companions` | The mounts and companions a fresh install has |
| `LoGD:Titles`, `LoGD:Experience` | The titles by dragon kills and the experience each level needs |
| `Template:LoGD monster`, `LoGD master`, `LoGD item row`, `LoGD navbox`, `LoGD generated`, `LoGD level nav`, `LoGD columns` | The templates, with TemplateData, kept in `scripts/wiki/templates/` |
| `Category:LoGD ...` | The categories the pages use, from the same folder |
| `File:LoGD creature ...`, `LoGD master ...`, `LoGD mount ...`, `LoGD race ...`, `LoGD road monster ...` | The portraits |

A creature's page is `LoGD:Monsters/<name>`, spelled as the game spells it, with colour codes taken out and the few
characters a title cannot hold changed (a slash would start a subpage, so it becomes a hyphen). It is one page for each
creature, as in the LoRD wiki, so searching for a monster by name finds its page, and a level's page is only a table of
links. Where two creatures have the same name, each page gets the level added in brackets (`Loneliness (level 17)`), and
two with the same level get the creature's number too. The plain name then leads to a list of the choices. The spelling
is the game's own, `Armor`, with `LoGD:Armour` as a redirect.

The generator does not write the front page, the guides, the places, the races, the specialties, the forest events or the
module pages. Those are written by hand (or by the sessions that own them) and are never touched. Every generated page
ends with `{{LoGD generated}}`, which says so and files the page under `Category:LoGD generated`, and a text in game
colours or with `%w` style placeholders is turned into plain words, with the player's own words in brackets, such as
`(your name)`.

## The pictures

Every upload is a portrait from `assets/custom/portraits/` (creatures, masters, mounts and the race pictures) or
`assets/villages/monsters/` (the Villages module's road monsters), which are the pictures generated by Dragonsys. The
manifest names the local file, the wiki file name and a description file. The description says the image was generated by
Dragonsys, gives the credit line "Art by Dragonsys, CC BY-SA 4.0" with a link to the license, names the original in the
repository and puts the file in `Category:LoGD portraits`. The credit line and the address are read from the art's own
`LICENSE` file in each folder, and the generator stops if a folder has none. A picture in `assets/custom/` must also be in
that folder's `SHA256SUMS` with the same hash. The description holds no prompt, and the header banner is not part of
the upload.

## Checks

`tests/unit/WikiWikitextTest.php` and `WikiPagesTest.php` check the builders (escaping of `|`, `[[`, `{{`, `=` and `<`, a name
shared by two creatures, the same bytes twice, the manifest and the publisher's refusals). `tests/tooling/test_wiki_generator.py`
runs the whole build against the installed test database and checks the counts above, that every link, template, category and
file a page uses is one the build owns, the uploads' license and wording, and a dry run of the publisher; it needs no database for
the template files and the ignored folder. PHPStan checks `scripts/wiki/` at level 6 (`phpstan-new.neon`).
