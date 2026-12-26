# Contributing

Resurrection Enhanced is a modified version of Resurrection, maintained by Dragonsys. Its first release, `1.5.0`, came
out on 2026-12-08, `1.6.0` on 2026-12-12, `1.6.1` on 2026-12-14, `1.7.0` on 2026-12-16, `1.8.0` on 2026-12-21, and
`1.9.0`, the latest, on 2026-12-26; `dev` carries the next version. The plan and where it stands are in
[ROADMAP.md](ROADMAP.md).

This guide has two halves. The first is for anyone who wants to tell me about a problem or an idea: how to write an
issue I can act on. The second is for anyone who wants to send a change.

## Before you open an issue

A few minutes of looking saves us both a round trip.

- **Search the issues, open and closed.** Use the search box on the
  [issues page](https://github.com/Dragonsys/lotgd-resurrection-enhanced/issues) and remove the default `is:open`
  filter. If your problem or idea is already there, add what you know to that issue instead of opening a new one. A
  closed issue may already say why something works the way it does.
- **Check the known issues.** Each release's notes end with a "Known issues" section; the latest is in
  [RELEASE-NOTES-1.9.0.md](RELEASE-NOTES-1.9.0.md). Also read the deliberate
  [changes from 1.1.2](CHANGES-FROM-1.1.2.md): something that looks like a bug may be on purpose.
- **Find out where the problem lives.** The game bundles 26 modules (the villages, the contracts, the dragon, the
  drinks, the race modules and the rest, listed in [MODULE-POLICY.md](MODULE-POLICY.md)). A problem in one of those
  belongs here. Every other module, such as one you installed from the Modules page's compatible list, is kept in the
  module repository, [Dragonsys/lotgd-modules](https://github.com/Dragonsys/lotgd-modules): report a problem in one of
  those there.
- **A security problem is not an issue.** It goes through [SECURITY.md](SECURITY.md), privately.

## Write a good bug report

Open an [issue](https://github.com/Dragonsys/lotgd-resurrection-enhanced/issues) and give me:

- **A title that says what is wrong.** "Bank: depositing 0 gold shows an error page" helps; "bug" or "it doesn't work"
  does not. Name the page or the feature first, then the problem.
- **The game version.** The footer of every page shows it ("Version: Resurrection Enhanced ...").
- **Your PHP and database versions**, and whether you play locally or on a server. Add your browser, and whether it is
  a phone, a tablet or a computer, when the problem is how a page looks or behaves on screen.
- **What you did, step by step**, starting from a place I can reach (for example "a new level 1 warrior in the
  village"). Say which page you were on and what you pressed.
- **What you expected, and what happened instead.** Say both, even when they seem obvious.
- **The exact error text**, copied, not retyped: from the page, or from your server's PHP error log. Remove anything
  secret first (see "Never post", below).
- **Whether it happens with the modules that are not bundled switched off.** If you run modules from the compatible
  list, turn them off on the Modules page and try again. Say what you found either way; it tells me where to look.
- **One problem per issue.** Two problems in one issue can only be fixed and closed together. Open two.

A screenshot helps when the problem is how something looks. Leave out anything that shows another player's name or
address.

## Write a good feature request

The most useful request starts with the problem, not the solution. I may find a better fix than the one you had in
mind, or find that something already does the job. Say:

- **The problem or wish first.** Who it helps (players, staff, the host) and when it comes up. "A host cannot tell
  who earned the most gold today" gives me something to design for; "add a column" does not.
- **Then your idea.** How you would solve it.
- **What players see, and what staff see.** The pages and buttons, in a few sentences. Say how it should look on a
  phone as well: every page has to work at phone width.
- **Settings and their defaults.** Which parts a host should be able to switch or tune in Game Settings, and what each
  one is when the game is installed. A change to how the game plays should be off, or match today's behavior, until a
  host turns it on.
- **What must not change.** An existing behavior, a price, a score, a page someone relies on.
- **Anything it resembles.** If another version of Legend of the Green Dragon, or a module, already does something like
  it, name it and say how yours differs. Do not paste its code or art: nothing from another fork is copied in
  (see "The rules every change keeps", below).
- **Whether it belongs in the game or in a module.** Something every game needs belongs in the game. Something only
  some hosts want, or that adds a place, an item or a rule of its own, is often better as a module.
  [MODULE-POLICY.md](MODULE-POLICY.md) says which modules ship with the game and how others are added, and
  [MODULE-AUTHOR-GUIDE.md](MODULE-AUTHOR-GUIDE.md) says what a module can do. If you are not sure, say so and give your
  reasons; I decide.

## Never post

Never put any of these in an issue, a comment or a pull request, even in a screenshot or a log:

- a password, a token or a mail login;
- your configuration file (`dbconnect.php`), or anything copied from it;
- real player data: names, mail addresses, IP addresses or a database dump;
- the details of how to exploit a problem.

If you must show a log, replace the secret parts with `[removed]`. A security problem goes through
[SECURITY.md](SECURITY.md), privately.

## An example bug report

This one is invented. It has what I need to find the problem in a few minutes.

```text
Title: Bank: depositing 0 gold shows an error page

Version: Resurrection Enhanced 1.9.0 (the footer of every page)
PHP 8.4.2, MariaDB 11.4, a local game on Windows, Firefox 140 on a computer.

Steps:
1. Sign in as a new level 1 warrior and go to the village.
2. Open the Bank.
3. Leave the Deposit box empty (or type 0) and press Deposit.

Expected: the bank tells me to give an amount and leaves my gold as it is.
Actual: a page with the words "Something went wrong" and nothing else. My gold is unchanged.

Error text from the PHP error log:
  PHP Warning: Division by zero in [removed]/bank.php on line 212

It happens every time, and also with all the modules that are not bundled switched off.
Typing 5 works. Typing -5 shows the right message.
```

## An example feature request

This one is invented too.

```text
Title: Hall of Fame: a "Gold today" column on the gold list

Problem: As a host I want to see who earns gold fastest, to spot a bug or a cheat early. The Hall of Fame shows
total gold, so I cannot tell who earned the most today. Players ask me the same question.

Idea: one more column, "Gold today", on the gold list of the Hall of Fame.

Players see: the column on the gold list, and nothing else changes. Staff see the same list. On a phone the column
drops under the name, as the other columns do.

Settings: a Game Settings switch "Show gold earned today in the Hall of Fame", off by default, so the page stays as
it is until a host turns it on.

Must not change: the order of the list (still by total gold) and the existing columns.

Resembles: a module for 1.1.2 that added a "today" column to a list; I do not remember its name.

Game or module: I think the game, because the Hall of Fame is one of its own pages, but a module hook on the list
would also do.
```

## What happens next

I read every issue. I add labels so that the list can be sorted:

- the kind: `bug`, `enhancement`, `documentation` or `question`;
- what it touches: `gameplay`, `quality-of-life`, `security`, `accessibility`, `optional` (off by default: a setting or
  a module), and an `area:` label such as `area: forest`, `area: shops` or `area: modules`;
- how I settled it: `duplicate`, `invalid` or `wontfix`. `good first issue` and `help wanted` mark work where I would
  welcome help.

I may ask you questions in the issue, so look at it again after a few days.

- **`needs decision`** means the issue waits on me: there is an open question I have to answer, or a choice I have to
  make, before anything is built. Your reasons and examples help me decide.
- **A milestone** means I plan the work for that release. An issue with no milestone is not scheduled, which is not a
  no.
- **Versions** follow [Semantic Versioning 2.0.0](https://semver.org/) ([VERSIONING.md](VERSIONING.md)): a fix goes
  in a patch release, a feature or a change of behavior in a minor release, and a change that breaks something that
  worked in a major one. `dev` carries the next version and `main` gets only releases.
- **I may say no.** The game keeps its license, its credits and its rules (below), and a request that would break one
  is closed with the reason.
- **A closed issue** means the work was merged, or it will not be done; the last comment says which.

## Send a change

Send a pull request against `dev` that does one thing. `main` gets only releases. It needs:

- **A test** that fails without the change and passes with it: PHPUnit in `tests/unit/`, or a tooling test in
  `tests/tooling/` when it needs the game's web server. Never remove, skip or weaken a test to get a pass.
- **A record** in [docs/CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md) when a player, an administrator or a host
  can notice the change: 1.1.2's behavior (read it at the tag `historical-source-1.1.2`), the new behavior and why.
- **An upgrade step** in `upgrades/` when the change touches the installed schema or rows, so that an upgraded
  database ends up the same as a fresh install ([upgrades/README.md](../upgrades/README.md)).
- **The living documents kept true**: a change to what a guide or reference describes updates it in the same commit
  ([docs/README.md](README.md) lists them). A change to a hook or a helper a module uses updates
  [docs/MODULE-AUTHOR-GUIDE.md](MODULE-AUTHOR-GUIDE.md).
- **The version weighed** by Semantic Versioning 2.0.0 ([VERSIONING.md](VERSIONING.md)): a change bigger than `dev`'s
  `-dev` version allows raises it in the same pull request.

The rules every change keeps:

- `LICENSE.txt` and `README.txt` stay byte for byte as 1.1.2 shipped them, and the tag `historical-source-1.1.2`
  never moves.
- The original authors' copyright line, the license block and the credit to Resurrection stay in the template's
  footer, with the template check and the built-in frame that show them ([NOTICE](../NOTICE) says how the software
  behaves).
- The game loads no Composer package when it runs, and gets no new dependency.
- Nothing from the module archive, and no other fork's code or art, is copied in.

## Run the checks

With PHP 8.4, 8.5 or 8.6, Composer 2 and Python 3:

```sh
composer install
python3 scripts/verify-historical-baseline.py
python3 scripts/validate-project.py
composer lint
composer analyse
vendor/bin/phpstan analyse -c phpstan-new.neon
```

PHPUnit (`composer test`) and the web tests need an empty disposable database, named in `RESURRECTION_TEST_DB_HOST`,
`RESURRECTION_TEST_DB_USER`, `RESURRECTION_TEST_DB_PASSWORD` and `RESURRECTION_TEST_DB_NAME`, and PHP's
`sendmail_path` set to `/bin/false`: tests never send mail. Run the web test shard that holds your test with
`python3 scripts/tooling-shards.py --shards 5 --shard N` (`--shards 5` alone lists the shards). Before a release, the
release upgrade check runs in both its modes (`python3 scripts/release-upgrade-check.py`, then with
`--release-ref HEAD`).

A change is checked by the full suite run locally before it goes to the test game: PHPUnit, all five web test shards,
lint, both PHPStan gates, Composer's checks, the historical verifier, the project validator and the release upgrade
check. On GitHub, the workflows in `.github/workflows` run the same checks on three PHP and database pairs, and a
SonarQube Cloud scan, for every pull request and every push to `main` and `dev` (maintenance task 46); a pull request
is merged only when they pass.

## How the project is run

Dragonsys decides what is done and tests each change on a test game before it is merged. Every change is a pull
request into `dev` on GitHub, merged once its checks pass. My Gitea repository is a mirror of GitHub's
(maintenance task 47): nothing is pushed to it.
