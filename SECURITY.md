# Security

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## Report a vulnerability

Report it privately. Do not put its details in a public issue, a pull request or a comment.

1. Use GitHub's private vulnerability reporting: on this repository's **Security** tab, **Report a vulnerability**.
   Only the maintainer sees the report.
2. If the tab has no such button, open an issue titled "Security contact" that says only that you have a report and
   asks for a private way to send it. Put no details of the problem in it.

Say which version you tested (every page's footer shows it), what you did, what happened and what you expected. Test
only on a game you run yourself: [local play](docs/MODERN-INSTALLATION.md#play-locally) sets one up on your own
computer. Never include a real password, real player data or anyone else's information.

`1.0.0` was released on 2026-11-21, and `1.1.0`, which added only the tasks Jim Lunsford named (his decision of
2026-11-30: there is no `1.0.1`), on 2026-12-05. The project takes bug fixes and the tasks Jim names. Fixes come in the
next release. `1.5.0`, this modified version's first release, came out on 2026-12-08; `dev` is `1.5.1-dev`.

## Scope

In scope: the code on `main` and in the latest release (today `1.1.0`). That is the game's pages, its libraries and the
24 bundled modules; the install and upgrade commands and `setup.php`; web maintenance (`webcron.php`); account mail;
and the release package.

Out of scope:

- **The historical 1.1.2 source.** The tag `historical-source-1.1.2` keeps it unchanged on purpose, with known
  high-severity defects and unsupported runtime assumptions. Never run it on a server the Internet can reach, even for a
  short demo.
- **A host's own server**: its TLS, proxy, file permissions, database user, backups and monitoring. Each host
  completes these on their own server: the host checklist in the
  [host guide, section 14](docs/HOST-GUIDE.md#14-the-host-checklist).
- **Modules that are not bundled.** Only the 24 bundled modules, and the modules on the compatible module list whose
  files match a tested version, install ([docs/MODULE-POLICY.md](docs/MODULE-POLICY.md)); the compatible ones are not
  certified as the 24 are.
- **What is already recorded as open**: the independent security review, which has not been done (below), and the
  "Left over" column of the security status record.

## Public hosting status

Each security control, its evidence in the tests and what is left over are in
[docs/SECURITY-STATUS.md](docs/SECURITY-STATUS.md). What stands between a server and a public game is in two lists
(Jim's decision J1 of 2026-11-30): the project's gates, each with its evidence
([security status, "Public hosting: the project's gates"](docs/SECURITY-STATUS.md#public-hosting-the-projects-gates)),
and the host checklist that each host completes on their own server
([host guide, section 14](docs/HOST-GUIDE.md#14-the-host-checklist)). Every project gate is met, and on Jim's decision
of 2026-12-05 the restriction is lifted in `1.1.0`'s version commit (maintenance task 23), in effect with the `1.1.0`
release of 2026-12-05: `project.json` sets
`public_game_hosting_approved` to `true`, and `commercial_use_approved` stays `false`, as the license is noncommercial.
The independent security review stays undone (Jim's decision J2), and hosting is approved without it. The status, in
the maintainer's words:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.
