# Contributing

Resurrection Enhanced is a modified version of Resurrection, maintained by Dragonsys. Its first release, `1.5.0`, came
out on 2026-12-08, `1.6.0` on 2026-12-12, `1.6.1` on 2026-12-14, and `1.7.0`, the latest, on 2026-12-15; `dev` works
toward the next. The plan and where it stands are in [ROADMAP.md](ROADMAP.md).

## Report a bug

Open an [issue](https://github.com/Dragonsys/lotgd-resurrection-enhanced/issues) and say:

- the version: the footer of every page shows it ("Version: Resurrection Enhanced ...");
- your PHP and database versions, and whether you play locally or on a server;
- what you did, what happened, and what you expected.

Check two lists first: the known issues in the current release notes (the first documents under
[Start here](README.md#start-here)), and the deliberate [changes from 1.1.2](CHANGES-FROM-1.1.2.md).

Never post a password, a configuration file, real player data or exploit details in an issue. A security problem goes
through [SECURITY.md](SECURITY.md), privately.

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
request into `dev` on GitHub, merged once its checks pass. The owner's Gitea repository is a mirror of GitHub's
(maintenance task 47): nothing is pushed to it.
