# assets

The files the Resurrection UI serves as they are: its original art, its stylesheets and its fonts.

## The art and its license

The art is original SVG drawn by Claude for Phoenix 2:33 LLC and approved by Jim Lunsford. It is Copyright (c) 2026
Phoenix 2:33 LLC and licensed under the Creative Commons Attribution-ShareAlike 4.0 International license
(CC BY-SA 4.0); the full text is in [`LICENSE`](LICENSE).

The license covers exactly four folders and four files:

- `scenes/`
- `portraits/`
- `icons/`
- `brand/`: the source of the game's icon, the green L (maintenance task 28; the dragon eye of Phase 6 task 17 before it)
- the icon built from it, in the game's top folder: `favicon.ico`, `favicon.png`, `favicon.svg` and
  `apple-touch-icon.png` (`scripts/art/build_favicon.py`)

It does not cover `fonts/` (each font family keeps the SIL Open Font License 1.1 in its own `OFL.txt`, see
`docs/THIRD-PARTY-LICENSES.md`) or `ui/` (the stylesheets are code, under the core license: CC BY-NC-SA 2.0 and
`LICENSE.txt`, see `NOTICE`), or any other file in the repository.

Credit to use wherever the art is shown or shared outside the game:

> Art by Phoenix 2:33 LLC, CC BY-SA 4.0

## Layout

```
assets/
  LICENSE                     CC BY-SA 4.0 for scenes/, portraits/, icons/, brand/ and the game's icon files
  README.md                   this file
  scenes/<place>.svg          scene banners, 1200x320: village, forest, fallback, and the 17 places of batch 2
  portraits/race/<race>.svg   race portraits, 200x240: human, elf, dwarf, troll, unknown
  portraits/creature/<id>.svg            foe portraits, 200x240, batch 4: each seeded creature, by creatureid
  portraits/creature/green-dragon.svg    the Green Dragon
  portraits/creature/fallback/<type>.svg one per creature type, plus unknown
  portraits/creature/kit.json            the parts kit: one recipe per portrait, the source of batch 4
  portraits/master/<id>.svg              each seeded training master, by masterid
  portraits/SHA256SUMS                   the SHA-256 of batch 4's 313 SVGs (paths relative to assets/)
  icons/<name>.svg            line icons on a 24px grid: the 18 character panel icons of batch 3
  brand/enhanced-l.svg        the game's icon, the green L, 64x64; scripts/art/build_favicon.py builds favicon.ico,
                              favicon.png, favicon.svg and apple-touch-icon.png from it (maintenance task 28)
  fonts/<family>/             woff2 faces and OFL.txt (SIL OFL 1.1)
  ui/                         tokens.css, fonts.css, resurrection.css
```

`src/Ui/Art.php` picks the files: the scene by page (`home.php` and `village.php` show the village, `forest.php` the
forest, and since Phase 5 task 12 each place's own page its place: `inn.php` the inn, `bank.php` the bank, `pvp.php` the
fields, and so on; a bundled module's page the scene of the place it happens in, Seth's song and Violet at the inn for
example; every other player page the fallback; popups, superuser, editor and operator pages none; a module can name its
own scene with the `scene` hook), and the portrait by race (the race lowercased; any other race, or none, gets
`unknown`), and since Phase 5 task 13 the character panel's icons by name (`Art::icon()`: one of the 18 names below,
otherwise nothing), and since Phase 5 task 14 a foe's portrait on its battle card (a seeded creature's by creatureid,
a seeded master's by masterid, the Green Dragon's, a PvP victim's race portrait; any other creature the fallback of
the type a module names with the `creatureportrait` hook, or `unknown`). `docs/UI-DESIGN-SPEC.md` has the image rules, the icon list and where each is used, the scene list with its mapping rules, and the art palette.

## Batch 1 (Phase 5 task 5)

| File | SHA-256 |
|---|---|
| `portraits/race/dwarf.svg` | `9976f0c05e009026a8e59caa3fc339e61c62d8b236e2601a7e911424b21e35f8` |
| `portraits/race/elf.svg` | `4f56c5f2489053e4d2bc9616f4fbfbadcca7e74cdee9f5a2a4d68e2bc090cc9c` |
| `portraits/race/human.svg` | `b6a03c33be1c9e9636e578b5f074c944483f92c49ac0fdc71acb59bc89d59fcd` |
| `portraits/race/troll.svg` | `284177c9fe9a07837a7cfc1321ec972d9530746f9ca23decaf44b314b9a9f7a1` |
| `portraits/race/unknown.svg` | `924c715f91f4938887154e334cc9f8250d6d50cf504c2042eae9777625cabc31` |
| `scenes/fallback.svg` | `9869c11fa1588d16db2e5c05774b824e3402409e1f820fa4a891d91a2a6541d5` |
| `scenes/forest.svg` | `26c9d2b6e12e37030d18de04cf0ff6fb2ecf16dda54df51353c6ca34739389e3` |
| `scenes/village.svg` | `5113b4c2d7256e9466f72742d1bd41630757f5904b3dd653eb9db1073eda2e06` |

## Batch 2 (Phase 5 task 12)

The location scenes, approved by Jim on 2026-11-01. They use only colors already in the art palette.

| File | SHA-256 |
|---|---|
| `scenes/armor.svg` | `115ead5d1ababe762134c2cb6c653b54a00c7e287f628d8b6209897ef7d96f38` |
| `scenes/bank.svg` | `256923ca0f8cc396c610b6eb825d9a1e2d4be8caaff8bfc7d925afef2573e9d6` |
| `scenes/clan.svg` | `b2368ffeb7e15003d7d649094e30ed67bbfc0593419313ac399c8252c890b0ef` |
| `scenes/dragon.svg` | `5d71224de2d40dcd9bf74a262832906e4aaab992391ce11f503ccb7dce5a2770` |
| `scenes/fields.svg` | `fe0528561d41f815efb3caa61db3aae4acd2e6ef896ccf1cfee2e45f3313987e` |
| `scenes/gardens.svg` | `0c854fbac31e7b3890e205f635b8acd5fe32d4c75f4dc6a3fbf1d127e014a5f1` |
| `scenes/graveyard.svg` | `2fc1c01c44c5c28b8b20d69bdd6babc9e5f0fceec0db357484b7195d08f08914` |
| `scenes/gypsy.svg` | `9316f3b8e37847acb090fddde8cf7cd15b8f06fbd5a5c90722be0500d84dec25` |
| `scenes/healer.svg` | `53b7fa5bd9b6ec97103880443c553bf682f0f12052d69c9c49b3f19624aafc26` |
| `scenes/inn.svg` | `326d401485cad52a2962f9f3c53baa39cf7f66577242a2e3d766535eea3e665d` |
| `scenes/lodge.svg` | `8ad19edc6e51efd9e9516e2d2cb8a9f9d2aaf1b27d001e1492a6baa44ab8e29b` |
| `scenes/mercenarycamp.svg` | `2ec7e4d4b7b95b67afb02cf4717815f434c5f3e9e3da59faa614547cc0980a3b` |
| `scenes/rock.svg` | `57e8a5c154725409741de15373a9f4a0972b3a4319d97182aee4bfd85729e280` |
| `scenes/shades.svg` | `aeec36eeeb740d4f6cb2c22fd3df46806710926024f0e1670f548926c54ebcdc` |
| `scenes/stables.svg` | `e316875b62d063d0ea7b708a7a38e82aa8bc29a6bb3c43b9d684bf6be8bbe48e` |
| `scenes/train.svg` | `78c2371f80af364d3e1ed01d6edfa0d9c51841fa6e8c28734e98885524b82133` |
| `scenes/weapons.svg` | `97417d9d10db40dea471030074a08e6d60b719e44c96b32d00129d040fb1d1cf` |

## Batch 3 (Phase 5 task 13)

The character panel's icons, approved by Jim on 2026-11-05: line icons on a 24px grid (`viewBox="0 0 24 24"`), 1.8
stroke, round caps and joins, each one color by meaning and drawn at 16px beside its label. Each file is named for the
English label it stands beside, lowercased. They use only colors already in the art palette.

| File | SHA-256 |
|---|---|
| `icons/armor.svg` | `963d7a956f1fead770ff9563df7218f596f52bf30b96d7af5becff16fc9ae6ae` |
| `icons/attack.svg` | `143c5b73a3d993ef7741f152ac1a67eb410a85e85fee554bfff78f9ceb058c4d` |
| `icons/buffs.svg` | `20bbc7c6ae06ae8ae6520ac1008880dbcc45ac43fed4059816beb6d8e0d1c1b1` |
| `icons/companions.svg` | `415177aa071d92f674801a3f035b48981691f0fea74c24b2ae404048d7522c04` |
| `icons/defense.svg` | `4f4876b8601aa440711d6bb566dfc68b78c822f0c63785e68be1eb2dff0c4410` |
| `icons/experience.svg` | `3630c79f29eba85261575ca4dad73f5174ab9638b106cae9d9e746cfe18a60a6` |
| `icons/favor.svg` | `80f70941091987e73f3f03db092103ea0b6947a616c8dd3be2587038a0dd250a` |
| `icons/gems.svg` | `7176f2f7a69577bb7c4e63e173950490c3e3301456d33c66f684b735b230944d` |
| `icons/gold.svg` | `70969655290bf4b09913e31b54de49787531be7587ff2ed7ee482fc6e505298b` |
| `icons/hitpoints.svg` | `da8e73153f8905e2be37c9529f2544a920eb72b8c51e0c7b0d84440ab67eec87` |
| `icons/mount.svg` | `80c954cc51cc27baa3ccef0125852b4c9d677f4908fdac7d097ec7fa6922dd4a` |
| `icons/psyche.svg` | `1bbe230727083ea5fba32fd9544d1959c950ec1f1282c8fe4ce55bbf4b53a01e` |
| `icons/soulpoints.svg` | `b6e67ebd63990f5d10388b9681a83b96676f97c03dc417d63a9f7615eea8b57b` |
| `icons/spirit.svg` | `edaf79ce2b087d6d0ee31b79b5f897d37564bd161fc7b78a497beaeeb852646f` |
| `icons/spirits.svg` | `f149f22778c999abf8c8d21b5c17123599de42cb2cfd7a47d1929f651c49140e` |
| `icons/torments.svg` | `5c987dd7745f9d34077adb2baaa01bc3f2d36daa72f859f8df27a7084b7e1653` |
| `icons/turns.svg` | `261ba7b4b15f476a47bb7f28b1f89900ae42328b456b40daa9cf7e4e0c83fc13` |
| `icons/weapon.svg` | `c5535706a49bf59fd0be6f29f4d634c9d91ee918fb791adca490676f034eeadc` |

## Batch 4 (Phase 5 task 14)

The foe portraits, approved by Jim on 2026-11-05: 313 SVGs, 200x240 like the race portraits, in an arched frame
tinted by creature type. 288 are the seeded creatures (`portraits/creature/<creatureid>.svg`), 14 the seeded training
masters (`portraits/master/<masterid>.svg`), one the Green Dragon (`portraits/creature/green-dragon.svg`) and 10 the
fallbacks (`portraits/creature/fallback/<type>.svg`: humanoid, beast, undead, spirit, monster, demon, construct,
plant, dragon and unknown). They use only colors already in the art palette.

Too many to list here, their checksums are in `portraits/SHA256SUMS` (run `sha256sum -c portraits/SHA256SUMS` in
this folder), and these two files are pinned:

| File | SHA-256 |
|---|---|
| `portraits/SHA256SUMS` | `2f660ccc4f756042a01450991612a5075fcfa4b60475e1103d355192323060d0` |
| `portraits/creature/kit.json` | `a3234d759c889721ff96b1dda8d7877781993ef33ee9e96133ce1ddc52f32fc1` |

### The parts kit and the generator

The portraits are not drawn one by one: each is layered from parts by `scripts/art/build_creature_portraits.py` (code,
under the core license like the other scripts), from its recipe in `portraits/creature/kit.json`. The kit has five
groups, keyed as the files are: `creature` (by creatureid, with the creature's seeded name, level and weapon),
`master` (by masterid, with the same), `special` (`green-dragon`), `fallback` (by type), and `paths`, where each
group's files go. A recipe names a `type` (the body, the frame's tint and the eyes' height) and, each optional, the
parts: `headgear` (crown, hood, hat, helmet, flame, leaves, halo), `ears` (bat, rabbit, cat, pointed, round), `horns`
(horns, unicorn, antlers), `wings`, `eyes` (dots, glow, slits, cyclops, sockets, many, square) with `eye_color`,
`mouth` (tusks, fangs, beard, darkbeard, grin), `hair` (short, long, bun, spiky) with `hair_color`, `collar` (a
color), `held` (sword, staff, bow, club, dagger, scythe, axe, book, mug) and `tint` (a color in place of the type's).
The `name` is the SVG's title. The generator only draws: the same kit gives the same bytes.

To add a creature's portrait (a creature a fresh install seeds, which the kit must then hold), or to change one:

1. add or change its recipe in `portraits/creature/kit.json`, keyed by its creatureid, with its seeded name, level and
   weapon; no two recipes at the same level may be the same;
2. rebuild into an empty folder and copy the result here:
   `python3 -I scripts/art/build_creature_portraits.py assets/portraits/creature/kit.json /tmp/portraits`;
3. regenerate `portraits/SHA256SUMS`, in `assets/`:
   `find ./portraits/creature ./portraits/master -name '*.svg' | LC_ALL=C sort | xargs sha256sum > portraits/SHA256SUMS`,
   and update the two pins above and in `tests/tooling/test_art.py`;
4. as with all art, the new drawing is the maintainer's to approve first.

`tests/tooling/test_portraits.py` rebuilds the kit into a temporary folder and checks the result is the committed
files byte for byte, that the kit holds exactly the seeded creatures and masters, and every file against
`portraits/SHA256SUMS`.

`tests/tooling/test_art.py` checks every file under `scenes/`, `portraits/` and `icons/` against these tables (batch 4
through `portraits/SHA256SUMS`).

## Adding or changing art

New art is approved by the maintainer and added as new files with their SHA-256 checksums. A task:

1. verifies every checksum before using a file, and stops if any differs;
2. commits the files byte for byte at their paths (a change to a piece of art is a new, approved file,
   never an edit here);
3. adds each file and checksum to the table above and to `tests/tooling/test_art.py`;
4. keeps every color within the art palette in `docs/UI-DESIGN-SPEC.md`, or extends the palette there in the same
   task.

Every SVG here stays a plain drawing: no script, no event attribute, no `foreignObject`, no `href` or other external
reference, and under 16 KB. The static test enforces it.

## The custom art (maintenance tasks 49, 50 and 51)

Art by Dragonsys replaces the SVGs above one file at a time (issue #47). It is Copyright (c) 2026 Dragonsys under the
same license, CC BY-SA 4.0, and its own notice is `custom/LICENSE`, which covers `custom/` only.

Credit to use wherever it is shown or shared outside the game:

> Art by Dragonsys, CC BY-SA 4.0

```
assets/custom/
  LICENSE                       CC BY-SA 4.0, Copyright (c) 2026 Dragonsys
  SHA256SUMS                    the SHA-256 of every image here (paths relative to assets/custom/)
  portraits/master/<id>.webp    batch 1 (2026-12-09): the 14 training masters, 1254x1254
  portraits/race/<race>.webp    batch 2 (2026-12-09): the five race portraits, 1146x1372, transparent edge
  portraits/creature/fallback/<type>.webp
                                batch 2: the 10 creature fallbacks, 1199x1312, transparent edge
  portraits/creature/<id>.webp  batch 3 (2026-12-12): the 288 seeded creatures, by creatureid, 600x657
  portraits/creature/green-dragon.webp
                                batch 3: the Green Dragon, 600x657
  scenes/<place>.webp           batch 2: the 20 scene banners, 1200x400 since maintenance task 62
```

`src/Ui/Art.php` shows `custom/<folder>/<name>.webp`, or `.png`, in place of `<folder>/<name>.svg`, at the image's own
size; a name with no custom file keeps its SVG, which stays here as it is. A new file needs its line in
`custom/SHA256SUMS`, must replace an SVG the game has, and stays under 400 KB (`tests/tooling/test_custom_art.py`).
