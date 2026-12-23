# Provenance

## Core source

- Repository: https://github.com/jimlunsford/lotgd
- Preserved HEAD: `bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`
- Root tree: `4013a0ccc5227e87cd7a22de00b7c322d7aa237c`
- Files: 417; PHP files: 259; bundled module entrypoints: 24.
- Identity: **Legend of the Green Dragon 1.1.2 Dragonprime Edition with bundled maintenance fixes**.
- New-project baseline tag: `historical-source-1.1.2`.

The complete 11-commit core ancestry is preserved without rewriting original commit objects. Those 2019 GitHub uploads are Jim Lunsford's preservation activity, not original LoGD development history. `BUG FIXES.txt` records maintenance changes that were already present when the source was uploaded. It is kept at the historical tag, and Resurrection removed it on 2026-10-24. The upload history does not establish the precise dates or authorship of those changes.

Original authors include Eric Stevens and JT Traub. Preserve DragonPrime Development Team and individual source/module credits. Jim Lunsford is the preservation owner and Resurrection's maintainer, not an original LoGD author. No official continuation or endorsement is claimed.

The source is not authenticated against a canonical upstream release archive. Its internal version/schema/upgrade markers establish the 1.1.2 line; the maintenance record qualifies any claim of a pristine release.

## Module archive

- Repository: https://github.com/jimlunsford/lotgd-modules
- Preserved HEAD: `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`
- Root tree: `63662057e5b23b3488d45083af94cc39d89c8f69`
- 243 files; 205 PHP files; 187 module entrypoints; 18 supporting PHP files; 37 avatar GIFs.

All 37 module-tree files in core match the archive byte-for-byte. The archive adds 205 module-tree files and contains
all 59 active installer recommendations. It is historical reference material: no archive module or asset is imported.
Beyond the bundled modules (the 24 of 1.1.2 and the two this version adds), only the modules on the compatible module
list install. They are converted and tested in Dragonsys/lotgd-modules ([docs/MODULE-POLICY.md](MODULE-POLICY.md)).
Since 2026-12-15 the Cities module and `cityprefs` may go on that list (maintenance task 98), but they are not bundled.
The bundled Villages module (maintenance task 118) is not the archive's Cities module. It was written for this game and
takes none of its code or text.

## Reconstruction limits

Neither repository supplies an original server database, `dbconnect.php`, historical player data, module activation state or exact historical configuration. Resurrection, and this modified version, continue the software; they do not claim to recover an old server, its players or its data.

## Preservation contract

Neither source repository is modified by this work. Do not push branches/tags, issues, settings, releases or changes to them. Do not move/delete the new-project historical tag. This version's work happens in this repository, on `dev`, with `main` for releases. Keep the baseline manifest tied to the historical tag, not evolving main.

See [historical-core-manifest.sha256](provenance/historical-core-manifest.sha256) and [baseline.json](provenance/baseline.json). The verifier (`scripts/verify-historical-baseline.py`) checks commit, tree, file count, object type and each historical blob. The branches evolve; the tag does not.
