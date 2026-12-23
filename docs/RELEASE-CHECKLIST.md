# Release checklist

This is how a release of Resurrection Enhanced is cut. It happens on GitHub only (Dragonsys/lotgd-resurrection-enhanced,
which the Gitea repository mirrors), and only when I say `dev` is ready. Maintenance task 69 (issue #16) wrote this
checklist and adapted the release cut workflow (`.github/workflows/release-cut.yml`) to it. `1.5.0` was made the same
way by hand. The version rules are in [VERSIONING.md](VERSIONING.md).

## 1. The release's change on `dev`

One pull request into `dev`, its checks green, that:

- sets the version (`src/Version.php`, `project.json`, the line at the top of `VERSIONING.md`) to `X.Y.Z`;
- adds `docs/RELEASE-NOTES-X.Y.Z.md` and the release's entry in `CHANGELOG.md`, headed "X.Y.Z (not yet cut)" until
  its tag exists, and has `README.md`'s Status name it as `dev`'s version, with the latest release staying the last
  tag;
- takes the latest compatible module list from Dragonsys/lotgd-modules with
  `scripts/update-compatible-modules.py <commit>`;
- reviews every living document against the repository and the new version, and fixes what is out of date;
- writes the release's tag message in section 3 below.

## 2. Into `main`

A pull request from `dev` into `main`, titled "Release X.Y.Z". When every check is green, merge it. The merge commit is
the version commit the tag goes on.

## 3. The tag

The annotated tag `vX.Y.Z`, tagged by Dragonsys. Its message is the block below, byte for byte: the workflow takes it
from here at the version commit and checks it against the SHA-256 it is given. The first line names the version, and the
whole message is plain ASCII text with no Markdown, like the package's `INSTALL.txt`. The block holds the message of the
latest release cut, and the next release's change replaces it.

```
Legend of the Green Dragon - Resurrection Enhanced 1.8.0

The fifth release of Resurrection Enhanced, a modified version of Resurrection, after 1.7.0. A MINOR release by
Semantic Versioning 2.0.0: new features and changed behavior that upgrade cleanly from 1.7.0.

Public hosting: approved by the maintainer as of 1.1.0. Every project gate is met (docs/SECURITY-STATUS.md). Each host
completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public.
No independent security review has been done.

Based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford, itself based on Legend of the Green Dragon 1.1.2
DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime Development Team. Licensed under CC BY-NC-SA 2.0
(LICENSE.txt, NOTICE). Art by Dragonsys, CC BY-SA 4.0 (assets/custom/LICENSE).

Fresh installs, or an upgrade from 1.7.0 (five steps, 0017 to 0020 and 0022). New since 1.7.0: daily contracts at a
village Contract Board; bounties collected at Dag Durnick's table, with a notoriety score and a bounty board; forest
searches with their own odds; the last race and specialty listed first after a Dragon kill; the dragon's cave with its
own two buttons; 27 new scene banners; races beyond the four bundled ones; F.A.Q. pages that modules add; the bundled
Villages module, which does the old Cities module's job; an upgrade from setup.php that needs a sign-in and no token
file; a staff game reset (a new season or a new game); buttons to check for an update and to download the module list
at once; the compatible module list, which is taken again (352 modules). Notes: docs/RELEASE-NOTES-1.8.0.md.
```

## 4. The package and the release

1. At the version commit, build the package: `python3 scripts/build-release-package.py --out <folder outside the
   repository>`. It prints the zip's SHA-256; the zip is the same bytes wherever it is built.
2. Take the SHA-256 of the tag message: the block above, with one newline after its last line.
3. Run the **Release cut** workflow from the Actions tab, on `main`, with the version, the version commit's full SHA,
   the message's SHA-256 and the package's SHA-256. It checks every input first, then:
   - tags `vX.Y.Z` on the version commit (an existing tag is never moved, and a rerun accepts only the same tag);
   - builds the package twice and checks that both builds and the given SHA-256 agree;
   - publishes the GitHub release **Resurrection Enhanced X.Y.Z** with
     `legend-of-the-green-dragon-resurrection-X.Y.Z.zip` and its `.sha256`, and the notes from
     `docs/RELEASE-NOTES-X.Y.Z.md` at the tag. A release is marked Latest, and a test build (`X.Y.Z-rc.N`) is a
     pre-release;
   - downloads the zip back and checks its SHA-256.

## 5. After the release

1. Delete `dev` and make it again from `main`.
2. Its first change sets the next `-dev` version (`X.Y.(Z+1)-dev`, or the next MINOR's when the first change is a
   feature), with its own issue and pull request. It also records the cut: the changelog entry dated as the tag, and
   `README.md`'s Status naming `X.Y.Z` as the latest release, with its notes.
