# Security

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## Report a vulnerability

Report it privately. Do not put its details in a public issue, a pull request or a comment.

1. Use GitHub's private vulnerability reporting: on this repository's **Security** tab
   (https://github.com/Dragonsys/lotgd-resurrection-enhanced/security), **Report a vulnerability**. Only the maintainer
   sees the report.
2. If the tab has no such button, open an issue titled "Security contact" that says only that you have a report and
   asks for a private way to send it. Put no details of the problem in it.

Say which version you tested (every page's footer shows it), what you did, what happened and what you expected. Test
only on a game you run yourself: [local play](MODERN-INSTALLATION.md#play-locally) sets one up on your own
computer. Never include a real password, real player data or anyone else's information.

A problem found in Resurrection's own code is fixed here too; tell Resurrection's maintainer as well, through its
repository's security policy (https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/security).

## Scope

In scope: the code on `dev`, on `main` and in the latest release (today `1.9.0`). That is the game's pages, its
libraries, the 22 bundled modules and the compatible module check; the install and upgrade commands and `setup.php`;
web maintenance (`webcron.php`); account mail; the pictures staff upload; the Game List's listing
(`game_listing.php`) and the requests the game sends to the list; and the release package. Fixes come in the next release.

Out of scope:

- **The historical 1.1.2 source.** The tag `historical-source-1.1.2` keeps it unchanged on purpose, with known
  high-severity defects and unsupported runtime assumptions. Never run it on a server the Internet can reach, even for a
  short demo.
- **A host's own server**: its TLS, proxy, file permissions, database user, backups and monitoring. Each host
  completes these on their own server: the host checklist in the
  [host guide, section 14](HOST-GUIDE.md#14-the-host-checklist).
- **Modules that are not bundled.** Only the 22 bundled modules, and the modules on the compatible module list whose
  files match a tested version, install ([docs/MODULE-POLICY.md](MODULE-POLICY.md)); the compatible ones are tested in
  Dragonsys/lotgd-modules, not certified as the 22 are.
- **What is already recorded as open**: the independent security review, which has not been done (below), and the
  "Left over" column of the security status record.

## Public hosting status

Each security control, its evidence in the tests and what is left over are in
[docs/SECURITY-STATUS.md](SECURITY-STATUS.md). What stands between a server and a public game is in two lists: the
project's gates, each with its evidence
([security status, "Public hosting: the project's gates"](SECURITY-STATUS.md#public-hosting-the-projects-gates)),
and the host checklist that each host completes on their own server
([host guide, section 14](HOST-GUIDE.md#14-the-host-checklist)). Every project gate was met for Resurrection's `1.1.0`
release, whose maintainer approved public hosting then, and this version keeps them met: `project.json` sets
`public_game_hosting_approved` to `true`, and `commercial_use_approved` stays `false`, as the license is
noncommercial. The independent security review has not been done. The status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.
